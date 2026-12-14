<?php

namespace App\Modules\Warehouse\Services;

use Illuminate\Support\Facades\DB;

class StockLedgerVerifier
{
    /**
     * Recompute balances from `stock_ledger` and compare against `stock_balances`.
     *
     * @return list<array{
     *     branch_id: int,
     *     product_id: int,
     *     batch_id: int,
     *     location_id: int,
     *     status: string,
     *     ledger_units: int,
     *     balance_units: int,
     *     diff_units: int,
     * }>
     */
    public function verify(?int $branchId = null): array
    {
        $ledgerQuery = DB::table('stock_ledger')
            ->select([
                'branch_id',
                'product_id',
                'batch_id',
                'location_id',
                'status',
                DB::raw('SUM(qty_delta_units) as ledger_units'),
            ])
            ->groupBy('branch_id', 'product_id', 'batch_id', 'location_id', 'status');

        $balanceQuery = DB::table('stock_balances')
            ->select([
                'branch_id',
                'product_id',
                'batch_id',
                'location_id',
                'status',
                'quantity_units',
            ]);

        if ($branchId !== null) {
            $ledgerQuery->where('branch_id', $branchId);
            $balanceQuery->where('branch_id', $branchId);
        }

        /** @var array<string, array{branch_id: int, product_id: int, batch_id: int, location_id: int, status: string, ledger_units: int}> $ledgerMap */
        $ledgerMap = [];
        foreach ($ledgerQuery->get() as $row) {
            $key = $this->key((int) $row->branch_id, (int) $row->product_id, (int) $row->batch_id, (int) $row->location_id, (string) $row->status);
            $ledgerMap[$key] = [
                'branch_id' => (int) $row->branch_id,
                'product_id' => (int) $row->product_id,
                'batch_id' => (int) $row->batch_id,
                'location_id' => (int) $row->location_id,
                'status' => (string) $row->status,
                'ledger_units' => (int) $row->ledger_units,
            ];
        }

        /** @var array<string, array{branch_id: int, product_id: int, batch_id: int, location_id: int, status: string, balance_units: int}> $balanceMap */
        $balanceMap = [];
        foreach ($balanceQuery->get() as $row) {
            $key = $this->key((int) $row->branch_id, (int) $row->product_id, (int) $row->batch_id, (int) $row->location_id, (string) $row->status);
            $balanceMap[$key] = [
                'branch_id' => (int) $row->branch_id,
                'product_id' => (int) $row->product_id,
                'batch_id' => (int) $row->batch_id,
                'location_id' => (int) $row->location_id,
                'status' => (string) $row->status,
                'balance_units' => (int) $row->quantity_units,
            ];
        }

        $allKeys = array_unique(array_merge(array_keys($ledgerMap), array_keys($balanceMap)));
        $differences = [];

        foreach ($allKeys as $key) {
            $ledgerRow = $ledgerMap[$key] ?? null;
            $balanceRow = $balanceMap[$key] ?? null;

            $ledgerUnits = $ledgerRow['ledger_units'] ?? 0;
            $balanceUnits = $balanceRow['balance_units'] ?? 0;

            if ($ledgerUnits !== $balanceUnits) {
                $meta = $ledgerRow ?? $balanceRow;
                assert($meta !== null);

                $differences[] = [
                    'branch_id' => $meta['branch_id'],
                    'product_id' => $meta['product_id'],
                    'batch_id' => $meta['batch_id'],
                    'location_id' => $meta['location_id'],
                    'status' => $meta['status'],
                    'ledger_units' => $ledgerUnits,
                    'balance_units' => $balanceUnits,
                    'diff_units' => $balanceUnits - $ledgerUnits,
                ];
            }
        }

        return $differences;
    }

    private function key(int $branchId, int $productId, int $batchId, int $locationId, string $status): string
    {
        return "{$branchId}:{$productId}:{$batchId}:{$locationId}:{$status}";
    }
}
