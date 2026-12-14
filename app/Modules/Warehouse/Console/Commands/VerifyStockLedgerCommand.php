<?php

namespace App\Modules\Warehouse\Console\Commands;

use App\Modules\Warehouse\Services\StockLedgerVerifier;
use Illuminate\Console\Command;

class VerifyStockLedgerCommand extends Command
{
    protected $signature = 'ledger:verify {--branch= : Optional branch ID to verify}';

    protected $description = 'Recompute stock balances from the append-only stock_ledger and report any discrepancies.';

    public function handle(StockLedgerVerifier $verifier): int
    {
        $branchOpt = $this->option('branch');
        $branchId = is_numeric($branchOpt) ? (int) $branchOpt : null;

        $differences = $verifier->verify($branchId);

        if ($differences === []) {
            $this->info('Stock ledger verified: 0 discrepancies found.');

            return self::SUCCESS;
        }

        $this->error(sprintf('Stock ledger mismatch: %d discrepancy(ies) found.', count($differences)));
        $this->table(
            ['Branch', 'Product', 'Batch', 'Location', 'Status', 'Ledger Units', 'Balance Units', 'Diff'],
            array_map(static fn (array $d): array => [
                $d['branch_id'],
                $d['product_id'],
                $d['batch_id'],
                $d['location_id'],
                $d['status'],
                $d['ledger_units'],
                $d['balance_units'],
                $d['diff_units'],
            ], $differences),
        );

        return self::FAILURE;
    }
}
