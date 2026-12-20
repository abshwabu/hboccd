<?php

namespace App\Modules\Migration\Services;

use App\Modules\Migration\Contracts\DataQualityGateContract;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class DataQualityGateService implements DataQualityGateContract
{
    public function runMasterDataChecks(int $branchId): array
    {
        $issues = [];

        // 1. Blank status or missing/zero weight on products
        $badProducts = DB::table('products')
            ->where(static function ($q): void {
                $q->whereNull('status')
                    ->orWhere('status', '')
                    ->orWhereNull('weight_kg')
                    ->orWhere('weight_kg', '<=', 0);
            })
            ->get(['code', 'status', 'weight_kg']);

        foreach ($badProducts as $p) {
            $issues[] = [
                'code' => 'blank_status_or_weight',
                'severity' => 'error',
                'entity' => "product:{$p->code}",
                'message' => "Product [{$p->code}] has blank status or missing/zero weight_kg.",
            ];
        }

        // 2. Price vs computed shelf price mismatches (> 0.01 ETB tolerance)
        $priceMismatches = DB::table('price_list_items')
            ->join('products', 'products.id', '=', 'price_list_items.product_id')
            ->join('price_components', 'price_components.product_id', '=', 'products.id')
            ->where('price_components.effective_from', '<=', now()->toDateString())
            ->select('products.code', 'price_list_items.price_pre_vat', 'price_components.bottler_unit_price')
            ->get();

        foreach ($priceMismatches as $pm) {
            $shelf = Rounding::money((string) $pm->price_pre_vat);
            $base = Rounding::money((string) $pm->bottler_unit_price);
            if ($shelf->compareTo($base) < 0) {
                $issues[] = [
                    'code' => 'price_shelf_mismatch',
                    'severity' => 'warning',
                    'entity' => "product:{$pm->code}",
                    'message' => "Product [{$pm->code}] shelf price {$shelf} is below bottler base price {$base}.",
                ];
            }
        }

        // 3. Returnable products missing an empty-case link in returnable_links
        $missingReturnableLinks = DB::table('products')
            ->leftJoin('returnable_links', 'returnable_links.product_id', '=', 'products.id')
            ->where('products.is_returnable', true)
            ->whereNull('returnable_links.id')
            ->get(['products.code']);

        foreach ($missingReturnableLinks as $rp) {
            $issues[] = [
                'code' => 'missing_empty_case_sku',
                'severity' => 'error',
                'entity' => "product:{$rp->code}",
                'message' => "Returnable product [{$rp->code}] has no linked empty-case SKU in returnable_links.",
            ];
        }

        // 4. Duplicate customers by ID number or phone within branch
        $dupIds = DB::table('customers')
            ->where('branch_id', $branchId)
            ->whereNotNull('id_number')
            ->where('id_number', '!=', '')
            ->groupBy('id_number')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('id_number');

        foreach ($dupIds as $idNo) {
            $issues[] = [
                'code' => 'duplicate_customer_id',
                'severity' => 'error',
                'entity' => "customer_id:{$idNo}",
                'message' => "Duplicate customer ID number [{$idNo}] in branch #{$branchId}.",
            ];
        }

        $dupPhones = DB::table('customers')
            ->where('branch_id', $branchId)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->groupBy('phone')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('phone');

        foreach ($dupPhones as $phone) {
            $issues[] = [
                'code' => 'duplicate_customer_phone',
                'severity' => 'error',
                'entity' => "customer_phone:{$phone}",
                'message' => "Duplicate customer phone [{$phone}] in branch #{$branchId}.",
            ];
        }

        // 5. Customers with negative or missing credit limits
        $badLimits = DB::table('customers')
            ->where('branch_id', $branchId)
            ->where('type', 'account')
            ->where(static function ($q): void {
                $q->whereNull('credit_limit')->orWhere('credit_limit', '<', 0);
            })
            ->get(['code', 'credit_limit']);

        foreach ($badLimits as $c) {
            $issues[] = [
                'code' => 'invalid_customer_limit',
                'severity' => 'error',
                'entity' => "customer:{$c->code}",
                'message' => "Customer [{$c->code}] has negative or missing credit limit.",
            ];
        }

        // 6. Batches without expiry date
        $noExpiry = DB::table('batches')->whereNull('expiry_date')->get(['batch_code']);
        foreach ($noExpiry as $b) {
            $issues[] = [
                'code' => 'batch_missing_expiry',
                'severity' => 'error',
                'entity' => "batch:{$b->batch_code}",
                'message' => "Batch [{$b->batch_code}] has no expiry date.",
            ];
        }

        // 7. Locations over capacity
        $overCap = DB::table('locations')
            ->join('stock_balances', 'stock_balances.location_id', '=', 'locations.id')
            ->where('locations.branch_id', $branchId)
            ->where('locations.capacity_units', '>', 0)
            ->groupBy('locations.id', 'locations.code', 'locations.capacity_units')
            ->havingRaw('SUM(stock_balances.quantity_units) > locations.capacity_units')
            ->selectRaw('locations.code, locations.capacity_units, SUM(stock_balances.quantity_units) as used_units')
            ->get();

        foreach ($overCap as $loc) {
            $issues[] = [
                'code' => 'location_over_capacity',
                'severity' => 'error',
                'entity' => "location:{$loc->code}",
                'message' => "Location [{$loc->code}] holds {$loc->used_units} units, exceeding capacity {$loc->capacity_units}.",
            ];
        }

        $hasBlocking = collect($issues)->contains(static fn (array $i): bool => $i['severity'] === 'error');

        return [
            'passed' => ! $hasBlocking,
            'issues' => $issues,
        ];
    }

    public function runOpeningBalanceCrossChecks(int $branchId): array
    {
        // 1. Stock value vs GL Inventory (1200)
        $stockSub = Rounding::money((string) DB::table('inventory_costs')->where('branch_id', $branchId)->sum('total_cost_etb'));
        $stockGl = $this->glNetDebit($branchId, '1200');

        // 2. Empties value vs GL Empties (1250)
        $emptiesSub = Rounding::money((string) DB::table('empties_ledger')->where('branch_id', $branchId)->sum('value_delta'));
        $emptiesGl = $this->glNetDebit($branchId, '1250');

        // 3. Customer debts vs GL Receivables (1100)
        $arSub = Rounding::money((string) DB::table('sales_invoices')->where('branch_id', $branchId)->where('status', 'posted')->sum('net_due'));
        $arGl = $this->glNetDebit($branchId, '1100');

        // 4. Supplier balances vs GL Payables (2010, credit-normal)
        $supRow = DB::table('supplier_ledger')
            ->where('branch_id', $branchId)
            ->selectRaw('COALESCE(SUM(credit), 0) as cr, COALESCE(SUM(debit), 0) as dr')
            ->first();
        $apSub = Rounding::money(BigDecimal::of((string) ($supRow->cr ?? '0'))->minus(BigDecimal::of((string) ($supRow->dr ?? '0'))));
        $apGl = $this->glNetCredit($branchId, '2010');

        // 5. Trial balance debits equal credits
        $tbRow = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journals.branch_id', $branchId)
            ->where('journals.status', 'posted')
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as dr, COALESCE(SUM(journal_lines.credit), 0) as cr')
            ->first();
        $tbDr = Rounding::money((string) ($tbRow->dr ?? '0'));
        $tbCr = Rounding::money((string) ($tbRow->cr ?? '0'));

        $checks = [
            'stock_vs_gl_inventory' => $this->compare($stockSub, $stockGl),
            'empties_vs_gl_empties' => $this->compare($emptiesSub, $emptiesGl),
            'customer_debts_vs_gl_receivables' => $this->compare($arSub, $arGl),
            'supplier_balances_vs_gl_payables' => $this->compare($apSub, $apGl),
            'trial_balance_balanced' => $this->compare($tbDr, $tbCr),
        ];

        $allPassed = ! collect($checks)->contains(static fn (array $c): bool => ! $c['passed']);

        return [
            'passed' => $allPassed,
            'checks' => $checks,
        ];
    }

    private function glNetDebit(int $branchId, string $accountCode): BigDecimal
    {
        $row = DB::table('journal_lines')
            ->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journals.branch_id', $branchId)
            ->where('journals.status', 'posted')
            ->where('accounts.code', $accountCode)
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as dr, COALESCE(SUM(journal_lines.credit), 0) as cr')
            ->first();

        return Rounding::money(BigDecimal::of((string) ($row->dr ?? '0'))->minus(BigDecimal::of((string) ($row->cr ?? '0'))));
    }

    private function glNetCredit(int $branchId, string $accountCode): BigDecimal
    {
        return Rounding::money($this->glNetDebit($branchId, $accountCode)->negated());
    }

    /**
     * @return array{passed: bool, subledger: string, gl: string, variance: string}
     */
    private function compare(BigDecimal $sub, BigDecimal $gl): array
    {
        $variance = Rounding::money($sub->minus($gl));

        return [
            'passed' => $variance->compareTo(BigDecimal::zero()) === 0,
            'subledger' => (string) $sub,
            'gl' => (string) $gl,
            'variance' => (string) $variance,
        ];
    }
}
