<?php

namespace App\Modules\Finance\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Finance\Contracts\FinancialReportingServiceContract;
use App\Modules\Finance\Services\OperationalAutoPostingSyncService;
use App\Support\Rounding;
use Barryvdh\DomPDF\Facade\Pdf;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TrialBalancePage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Trial Balance';

    protected static ?string $title = 'Trial Balance';

    protected static ?string $slug = 'trial-balance';

    protected static ?int $navigationSort = 21;

    protected static string $view = 'filament.pages.trial-balance';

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
        $data = app(FinancialReportingServiceContract::class)->trialBalance($branchId, $this->asOfDate);

        $data['accounts'] = array_map(static function (array $acct): array {
            $dr = BigDecimal::of($acct['debit']);
            $cr = BigDecimal::of($acct['credit']);
            $acct['net'] = (string) Rounding::money($dr->minus($cr));

            return $acct;
        }, $data['accounts']);

        return $data;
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
        $filename = "trial-balance-{$this->asOfDate}.csv";

        return response()->streamDownload(static function () use ($report): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Account Code', 'Account Name', 'Type', 'Debit (ETB)', 'Credit (ETB)', 'Net Balance (ETB)']);
            foreach ($report['accounts'] as $acct) {
                fputcsv($handle, [
                    $acct['code'],
                    $acct['name'],
                    ucfirst((string) $acct['type']),
                    $acct['debit'],
                    $acct['credit'],
                    $acct['net'],
                ]);
            }
            fputcsv($handle, ['TOTAL', '', '', $report['total_debit'], $report['total_credit'], $report['balanced'] ? 'BALANCED' : 'OUT OF BALANCE']);
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportPdf(): StreamedResponse
    {
        $report = $this->report;
        $scope = $this->scopeLabel;
        $filename = "trial-balance-{$this->asOfDate}.pdf";

        $pdfBytes = Pdf::loadView('finance.pdf-statement', [
            'statementType' => 'trial_balance',
            'title' => 'Trial Balance',
            'subtitle' => "As of {$this->asOfDate}",
            'scope' => $scope,
            'report' => $report,
        ])->setPaper('a4', 'portrait')->output();

        return response()->streamDownload(static function () use ($pdfBytes): void {
            echo $pdfBytes;
        }, $filename, ['Content-Type' => 'application/pdf']);
    }
}
