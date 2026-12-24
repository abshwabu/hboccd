<?php

namespace App\Support;

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Illuminate\Support\Facades\DB;

/**
 * Centralized branch-scoped dropdown option builders for Filament forms & pages.
 * Ensures single-branch users (e.g. Shashemene or Kofele) never see another branch's
 * staff, zones, locations, bank accounts, POs, or invoices in dropdowns.
 */
class BranchOptions
{
    public static function currentBranchId(): ?int
    {
        if (! app()->bound(BranchContextContract::class)) {
            return null;
        }

        return app(BranchContextContract::class)->currentBranchId();
    }

    /**
     * Active staff assigned to the active branch (or global leadership if no branch filter).
     *
     * @return array<int, string>
     */
    public static function users(?int $branchId = null): array
    {
        $effectiveBranchId = $branchId ?? self::currentBranchId();

        $query = DB::table('users')
            ->where('users.is_active', true)
            ->orderBy('users.name');

        if ($effectiveBranchId !== null) {
            $query->where(static function ($q) use ($effectiveBranchId): void {
                $q->whereExists(static function ($sub) use ($effectiveBranchId): void {
                    $sub->select(DB::raw(1))
                        ->from('branch_user')
                        ->whereColumn('branch_user.user_id', 'users.id')
                        ->where('branch_user.branch_id', $effectiveBranchId);
                })->orWhereExists(static function ($sub) use ($effectiveBranchId): void {
                    $sub->select(DB::raw(1))
                        ->from('role_assignments')
                        ->whereColumn('role_assignments.user_id', 'users.id')
                        ->where('role_assignments.branch_id', $effectiveBranchId);
                });
            });
        }

        /** @var array<int, string> $options */
        $options = $query->pluck('users.name', 'users.id')
            ->map(static fn (mixed $v): string => (string) $v)
            ->all();

        return $options;
    }

    /**
     * Active warehouse zones strictly in the active branch.
     *
     * @return array<int, string>
     */
    public static function zones(?int $branchId = null): array
    {
        $effectiveBranchId = $branchId ?? self::currentBranchId();

        $query = DB::table('zones')
            ->leftJoin('branches', 'branches.id', '=', 'zones.branch_id')
            ->where('zones.is_active', true)
            ->orderBy('zones.code');

        if ($effectiveBranchId !== null) {
            $query->where('zones.branch_id', $effectiveBranchId);
        }

        /** @var array<int, string> $options */
        $options = $query->get(['zones.id', 'zones.code', 'zones.name', 'branches.code as branch_code'])
            ->mapWithKeys(static function (object $row) use ($effectiveBranchId): array {
                $label = $effectiveBranchId === null && is_string($row->branch_code)
                    ? "{$row->branch_code} / {$row->name} ({$row->code})"
                    : "{$row->name} ({$row->code})";

                return [(int) $row->id => $label];
            })
            ->all();

        return $options;
    }

    /**
     * Active warehouse locations scoped to the active branch (or all branches for inter-branch destinations).
     *
     * @return array<int, string>
     */
    public static function locations(?int $branchId = null, bool $includeAllBranches = false): array
    {
        $effectiveBranchId = $includeAllBranches ? null : ($branchId ?? self::currentBranchId());

        $query = DB::table('locations')
            ->leftJoin('branches', 'branches.id', '=', 'locations.branch_id')
            ->where('locations.status', 'active')
            ->whereNull('locations.archived_at')
            ->orderBy('locations.branch_id')
            ->orderBy('locations.code');

        if ($effectiveBranchId !== null) {
            $query->where('locations.branch_id', $effectiveBranchId);
        }

        /** @var array<int, string> $options */
        $options = $query->get(['locations.id', 'locations.code', 'branches.code as branch_code'])
            ->mapWithKeys(static function (object $row) use ($effectiveBranchId): array {
                $label = $effectiveBranchId === null && is_string($row->branch_code)
                    ? "{$row->branch_code} / {$row->code}"
                    : (string) $row->code;

                return [(int) $row->id => $label];
            })
            ->all();

        return $options;
    }

    /**
     * Active bank accounts strictly in the active branch.
     *
     * @return array<int, string>
     */
    public static function bankAccounts(?int $branchId = null): array
    {
        $effectiveBranchId = $branchId ?? self::currentBranchId();

        $query = DB::table('bank_accounts')
            ->where('is_active', true)
            ->orderBy('account_name');

        if ($effectiveBranchId !== null) {
            $query->where('branch_id', $effectiveBranchId);
        }

        /** @var array<int, string> $options */
        $options = $query->get(['id', 'account_name', 'account_no'])
            ->mapWithKeys(static fn (object $row): array => [(int) $row->id => "{$row->account_name} ({$row->account_no})"])
            ->all();

        return $options;
    }

    /**
     * Active Purchase Orders strictly in the active branch.
     *
     * @return array<int, string>
     */
    public static function purchaseOrders(?int $branchId = null): array
    {
        $effectiveBranchId = $branchId ?? self::currentBranchId();

        $query = DB::table('purchase_orders')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->whereNotIn('purchase_orders.status', ['cancelled'])
            ->orderByDesc('purchase_orders.id')
            ->limit(100);

        if ($effectiveBranchId !== null) {
            $query->where('purchase_orders.branch_id', $effectiveBranchId);
        }

        /** @var array<int, string> $options */
        $options = $query->get(['purchase_orders.id', 'purchase_orders.po_no', 'purchase_orders.load_number', 'suppliers.name as supplier_name'])
            ->mapWithKeys(static function (object $row): array {
                $load = is_string($row->load_number) && trim($row->load_number) !== '' ? " · Load {$row->load_number}" : '';
                $supplier = is_string($row->supplier_name) && $row->supplier_name !== '' ? " — {$row->supplier_name}" : '';

                return [(int) $row->id => "{$row->po_no}{$supplier}{$load}"];
            })
            ->all();

        return $options;
    }

    /**
     * Approved Supplier Invoices strictly in the active branch.
     *
     * @return array<int, string>
     */
    public static function approvedSupplierInvoices(?int $branchId = null): array
    {
        $effectiveBranchId = $branchId ?? self::currentBranchId();

        $query = DB::table('supplier_invoices')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'supplier_invoices.supplier_id')
            ->where('supplier_invoices.status', SupplierInvoice::STATUS_APPROVED)
            ->orderByDesc('supplier_invoices.id');

        if ($effectiveBranchId !== null) {
            $query->where('supplier_invoices.branch_id', $effectiveBranchId);
        }

        /** @var array<int, string> $options */
        $options = $query->get([
            'supplier_invoices.id',
            'supplier_invoices.supplier_invoice_no',
            'supplier_invoices.total_i',
            'suppliers.name as supplier_name',
        ])
            ->mapWithKeys(static fn (object $row): array => [
                (int) $row->id => "{$row->supplier_invoice_no} — {$row->supplier_name} (Payable ETB {$row->total_i})",
            ])
            ->all();

        return $options;
    }
}
