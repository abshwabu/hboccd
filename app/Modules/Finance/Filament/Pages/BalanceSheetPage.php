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

class BalanceSheetPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Balance Sheet';

    protected static ?string $title = 'Balance Sheet';

    protected static ?string $slug = 'balance-sheet';

    protected static ?int $navigationSort = 23;

    protected static string $view = 'filament.pages.balance-sheet';

    public bool $consolidated = false;

    public string $asOfDate = '';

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
        $this->asOfDate = CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();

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

        return app(FinancialReportingServiceContract::class)->balanceSheet($branchId, $this->asOfDate);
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
        $filename = "balance-sheet-{$this->asOfDate}.csv";

        return response()->streamDownload(static function () use ($report): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Section', 'Account Code', 'Account Name', 'Balance (ETB)']);
            foreach ($report['assets'] as $row) {
                fputcsv($handle, ['Assets', $row['code'], $row['name'], $row['amount']]);
            }
            fputcsv($handle, ['TOTAL ASSETS', '', '', $report['total_assets']]);

            foreach ($report['liabilities'] as $row) {
                fputcsv($handle, ['Liabilities', $row['code'], $row['name'], $row['amount']]);
            }
            fputcsv($handle, ['TOTAL LIABILITIES', '', '', $report['total_liabilities']]);

            foreach ($report['equity'] as $row) {
                fputcsv($handle, ['Equity', $row['code'], $row['name'], $row['amount']]);
            }
            fputcsv($handle, ['Equity', '—', 'Current Period Earnings', $report['current_earnings']]);
            fputcsv($handle, ['TOTAL LIABILITIES & EQUITY', '', '', $report['liabilities_and_equity']]);
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportPdf(): StreamedResponse
    {
        $report = $this->report;
        $scope = $this->scopeLabel;
        $filename = "balance-sheet-{$this->asOfDate}.pdf";

        $pdfBytes = Pdf::loadView('finance.pdf-statement', [
            'statementType' => 'balance_sheet',
            'title' => 'Balance Sheet',
            'subtitle' => "As of {$this->asOfDate}",
            'scope' => $scope,
            'report' => $report,
        ])->setPaper('a4', 'portrait')->output();

        return response()->streamDownload(static function () use ($pdfBytes): void {
            echo $pdfBytes;
        }, $filename, ['Content-Type' => 'application/pdf']);
    }
}
