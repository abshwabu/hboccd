<?php

namespace App\Modules\Finance\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Finance\Contracts\FinancialReportingServiceContract;
use App\Modules\Finance\Services\OperationalAutoPostingSyncService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncomeStatementPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Income Statement (P&L)';

    protected static ?string $title = 'Income Statement (Profit & Loss)';

    protected static ?string $slug = 'income-statement';

    protected static ?int $navigationSort = 22;

    protected static string $view = 'filament.pages.income-statement';

    public bool $consolidated = false;

    public string $fromDate = '';

    public string $toDate = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'finance.journals.view', $branchId);
    }

    public function mount(): void
    {
        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $this->fromDate = $now->startOfMonth()->toDateString();
        $this->toDate = $now->toDateString();

        $branchId = $this->consolidated ? null : app(BranchContextContract::class)->currentBranchId();
        app(OperationalAutoPostingSyncService::class)->syncAll($branchId);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncLedger')
                ->label('Sync Ledger')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    $branchId = $this->consolidated ? null : app(BranchContextContract::class)->currentBranchId();
                    $counts = app(OperationalAutoPostingSyncService::class)->syncAll($branchId);
                    $total = $counts['sales'] + $counts['supplier_invoices'] + $counts['supplier_payments'];

                    Notification::make()
                        ->title($total > 0 ? "Posted {$total} transaction(s) to General Ledger" : 'General Ledger is up to date')
                        ->success()
                        ->send();
                }),
            Action::make('exportCsv')
                ->label('Export CSV')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportCsv()),
            Action::make('exportPdf')
                ->label('Export PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('primary')
                ->action(fn (): StreamedResponse => $this->exportPdf()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getReportProperty(): array
    {
        $branchId = $this->consolidated ? null : app(BranchContextContract::class)->currentBranchId();

        return app(FinancialReportingServiceContract::class)->incomeStatement($branchId, $this->fromDate, $this->toDate);
    }

    public function getScopeLabelProperty(): string
    {
        if ($this->consolidated) {
            return 'Consolidated (All Branches)';
        }

        $branch = app(BranchContextContract::class)->currentBranch();

        return $branch !== null ? "{$branch->name} ({$branch->code})" : 'All Branches';
    }

    public function exportCsv(): StreamedResponse
    {
        $report = $this->report;
        $filename = "income-statement-{$this->fromDate}-to-{$this->toDate}.csv";

        return response()->streamDownload(static function () use ($report): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Section', 'Account Code', 'Account Name', 'Amount (ETB)']);
            foreach ($report['income'] as $row) {
                fputcsv($handle, ['Revenue / Income', $row['code'], $row['name'], $row['amount']]);
            }
            fputcsv($handle, ['TOTAL REVENUE', '', '', $report['total_income']]);

            foreach ($report['expenses'] as $row) {
                fputcsv($handle, ['COGS & Expenses', $row['code'], $row['name'], $row['amount']]);
            }
            fputcsv($handle, ['TOTAL EXPENSES', '', '', $report['total_expenses']]);
            fputcsv($handle, ['NET PROFIT / (LOSS)', '', '', $report['net_profit']]);
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportPdf(): StreamedResponse
    {
        $report = $this->report;
        $scope = $this->scopeLabel;
        $filename = "income-statement-{$this->fromDate}-to-{$this->toDate}.pdf";

        $pdfBytes = Pdf::loadView('finance.pdf-statement', [
            'statementType' => 'income_statement',
            'title' => 'Income Statement (Profit & Loss)',
            'subtitle' => "Period: {$this->fromDate} to {$this->toDate}",
            'scope' => $scope,
            'report' => $report,
        ])->setPaper('a4', 'portrait')->output();

        return response()->streamDownload(static function () use ($pdfBytes): void {
            echo $pdfBytes;
        }, $filename, ['Content-Type' => 'application/pdf']);
    }
}
