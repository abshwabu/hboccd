<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DeviationServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Purchasing\Events\PurchaseOrderApproved;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PurchaseOrderService implements PurchaseOrderServiceContract
{
    public const int DEFAULT_UNUSUAL_ORDER_PCT = 50;

    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
        private readonly SettingsContract $settings,
        private readonly DeviationServiceContract $deviations,
    ) {}

    public function recalculateTotals(PurchaseOrder $po): PurchaseOrder
    {
        $po->loadMissing('lines');
        $asOf = ($po->order_date ?? CarbonImmutable::now('Africa/Addis_Ababa'))->toDateString();

        $vatRate = $this->settingDecimal('vat_rate', $po->branch_id, '15');

        $totalA = BigDecimal::of('0.00');
        $softDrinksA = BigDecimal::of('0.00');
        $waterA = BigDecimal::of('0.00');
        $totalD = BigDecimal::of('0.00');

        foreach ($po->lines as $line) {
            $unitPrice = $line->unit_price !== null
                ? Rounding::unitPrice($line->unit_price)
                : $this->resolveApprovedComponentPrice($line->product_id, $asOf);

            $serviceCharge = $line->service_charge_per_case !== null
                ? Rounding::money($line->service_charge_per_case)
                : $this->resolveApprovedServiceCharge($line->product_id, $asOf);

            $qty = BigDecimal::of($line->qty_cases);
            $lineTotal = Rounding::money($qty->multipliedBy($unitPrice));

            $line->forceFill([
                'unit_price' => (string) $unitPrice,
                'service_charge_per_case' => (string) $serviceCharge,
                'line_total' => (string) $lineTotal,
            ])->save();

            $totalA = $totalA->plus($lineTotal);
            $totalD = $totalD->plus(Rounding::money($qty->multipliedBy($serviceCharge)));

            $exciseCode = $this->productExciseCode($line->product_id);
            if ($exciseCode === 'SOFT_DRINK') {
                $softDrinksA = $softDrinksA->plus($lineTotal);
            } elseif ($exciseCode === 'CARBONATED_WATER') {
                $waterA = $waterA->plus($lineTotal);
            }
        }

        $b = Rounding::money($softDrinksA->multipliedBy(25)->dividedBy(100, 10, RoundingMode::HalfUp));
        $c = Rounding::money($waterA->multipliedBy(10)->dividedBy(100, 10, RoundingMode::HalfUp));
        $e = Rounding::money($totalA->plus($b)->plus($c)->plus($totalD));
        $f = Rounding::money($e->multipliedBy($vatRate)->dividedBy(100, 10, RoundingMode::HalfUp));
        $g = Rounding::money($e->plus($f));

        $isUnusual = $this->isOrderUnusual($po);
        $requiresGm = $isUnusual || $this->exceedsLargeOrderValue($po->branch_id, $g);

        $po->forceFill([
            'total_ex_vat' => (string) $e,
            'total_incl_vat' => (string) $g,
            'is_unusual' => $isUnusual,
            'requires_gm_approval' => $requiresGm,
        ])->save();

        return $po->refresh()->load('lines');
    }

    public function overrideLinePrice(
        PurchaseOrderLine $line,
        string $newUnitPrice,
        string $reason,
        User $user,
    ): PurchaseOrderLine {
        /** @var PurchaseOrder $po */
        $po = $line->purchaseOrder()->withoutGlobalScopes()->firstOrFail();

        if ($po->status !== PurchaseOrder::STATUS_DRAFT) {
            throw new DomainException('PO line unit price can only be overridden while the PO is in draft.');
        }

        if (! $this->access->can($user, 'purchasing.purchase_orders.approve', $po->branch_id)) {
            throw new AuthorizationException('You do not have permission to override PO unit prices.');
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException('A reason is required to override a PO line unit price.');
        }

        $rounded = Rounding::unitPrice($newUnitPrice);
        if ($rounded->isNegative()) {
            throw new InvalidArgumentException('Unit price cannot be negative.');
        }

        $line->forceFill([
            'unit_price' => (string) $rounded,
            'price_override_reason' => trim($reason),
            'price_overridden_by' => $user->id,
        ])->save();

        $this->recalculateTotals($po);

        return $line->refresh();
    }

    public function check(PurchaseOrder $po, User $checker): PurchaseOrder
    {
        if ($po->status !== PurchaseOrder::STATUS_DRAFT) {
            throw new DomainException("Only draft POs can be checked (current status: {$po->status}).");
        }

        if (! $this->access->can($checker, 'purchasing.purchase_orders.edit', $po->branch_id)
            && ! $this->access->can($checker, 'purchasing.purchase_orders.approve', $po->branch_id)) {
            throw new AuthorizationException('You do not have permission to check purchase orders.');
        }

        $po = $this->recalculateTotals($po);
        if ($po->lines->isEmpty()) {
            throw new DomainException('Cannot check a purchase order with no lines.');
        }

        // SoD Rule 1: preparer cannot check
        $this->sod->assertAndRecord($checker, SodActions::PO_CHECK, "po:{$po->id}", $po);

        $po->forceFill([
            'status' => PurchaseOrder::STATUS_CHECKED,
            'checked_by' => $checker->id,
            'checked_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $po->refresh();
    }

    public function approve(PurchaseOrder $po, User $approver): PurchaseOrder
    {
        if ($po->status !== PurchaseOrder::STATUS_CHECKED) {
            throw new DomainException("Only checked POs can be approved (current status: {$po->status}).");
        }

        if (! $this->access->can($approver, 'purchasing.purchase_orders.approve', $po->branch_id)) {
            throw new AuthorizationException('You do not have permission to approve purchase orders.');
        }

        if ($po->requires_gm_approval && ! $this->userHasGmRole($approver, $po->branch_id)) {
            throw new AuthorizationException('This PO exceeds large_order_value or is flagged unusual and requires Owner/General Manager approval.');
        }

        // SoD Rule 1: preparer cannot approve AND checker cannot approve
        $this->sod->assertAndRecord($approver, SodActions::PO_APPROVE, "po:{$po->id}", $po);

        $po->forceFill([
            'status' => PurchaseOrder::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        PurchaseOrderApproved::dispatch(
            $po->branch_id,
            $approver->id,
            $po->id,
            $po->po_no,
            $po->total_incl_vat,
        );

        return $po->refresh();
    }

    public function markSent(PurchaseOrder $po, User $user): PurchaseOrder
    {
        if ($po->status !== PurchaseOrder::STATUS_APPROVED) {
            throw new DomainException("Only approved POs can be marked sent (current status: {$po->status}).");
        }

        if (! $this->access->can($user, 'purchasing.purchase_orders.edit', $po->branch_id)
            && ! $this->access->can($user, 'purchasing.purchase_orders.post', $po->branch_id)) {
            throw new AuthorizationException('You do not have permission to send purchase orders.');
        }

        $po->forceFill([
            'status' => PurchaseOrder::STATUS_SENT,
            'sent_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $po->refresh();
    }

    /**
     * @param  array<int, int>  $confirmedCasesByLineId
     */
    public function recordBottlerConfirmation(
        PurchaseOrder $po,
        array $confirmedCasesByLineId,
        CarbonInterface|string $confirmedDeliveryDate,
        User $user,
        ?string $bottlerOrderRef = null,
        ?string $loadNumber = null,
    ): PurchaseOrder {
        if (! in_array($po->status, [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_SENT], true)) {
            throw new DomainException("Bottler confirmation requires an approved or sent PO (current status: {$po->status}).");
        }

        if (! $this->access->can($user, 'purchasing.purchase_orders.edit', $po->branch_id)
            && ! $this->access->can($user, 'purchasing.purchase_orders.post', $po->branch_id)) {
            throw new AuthorizationException('You do not have permission to record bottler confirmations.');
        }

        $deliveryDate = $confirmedDeliveryDate instanceof CarbonInterface
            ? CarbonImmutable::instance($confirmedDeliveryDate)->toDateString()
            : CarbonImmutable::parse($confirmedDeliveryDate, 'Africa/Addis_Ababa')->toDateString();

        return DB::transaction(function () use ($po, $confirmedCasesByLineId, $deliveryDate, $bottlerOrderRef, $loadNumber): PurchaseOrder {
            $po->loadMissing('lines');

            foreach ($po->lines as $line) {
                $confirmed = $confirmedCasesByLineId[$line->id] ?? $line->qty_cases;
                if ($confirmed < 0) {
                    throw new InvalidArgumentException('Confirmed cases cannot be negative.');
                }

                $line->forceFill(['confirmed_cases' => $confirmed])->save();
            }

            $po->forceFill([
                'status' => PurchaseOrder::STATUS_CONFIRMED,
                'confirmed_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
                'confirmed_delivery_date' => $deliveryDate,
                'bottler_order_ref' => $bottlerOrderRef ?? $po->bottler_order_ref,
                'load_number' => $loadNumber ?? $po->load_number,
            ])->save();

            return $po->refresh()->load('lines');
        });
    }

    public function cancel(PurchaseOrder $po, User $user, string $reason): PurchaseOrder
    {
        if (! in_array($po->status, [PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_CHECKED, PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_SENT], true)) {
            throw new DomainException("Cannot cancel a PO in status [{$po->status}].");
        }

        if (! $this->access->can($user, 'purchasing.purchase_orders.edit', $po->branch_id)
            && ! $this->access->can($user, 'purchasing.purchase_orders.reverse', $po->branch_id)) {
            throw new AuthorizationException('You do not have permission to cancel purchase orders.');
        }

        $po->forceFill([
            'status' => PurchaseOrder::STATUS_CANCELLED,
            'notes' => trim(($po->notes ? $po->notes.' | ' : '').'Cancelled: '.$reason),
        ])->save();

        return $po->refresh();
    }

    public function assertUnorderedReceiptAllowed(int $branchId, Model $grnDocument): void
    {
        // Requires an approved DeviationLog for 'unordered_receipt' on this GRN
        $this->deviations->require('unordered_receipt', $grnDocument);

        // Verify the deviation was approved by an Owner/General Manager
        $approverId = DB::table('deviation_logs')
            ->where('process', 'unordered_receipt')
            ->where('document_type', $grnDocument->getMorphClass())
            ->where('document_id', $grnDocument->getKey())
            ->whereNotNull('approved_by')
            ->whereNotNull('approved_at')
            ->orderByDesc('id')
            ->value('approved_by');

        if (! is_numeric($approverId)) {
            throw new AuthorizationException('Unordered receipt requires General Manager deviation approval.');
        }

        /** @var User|null $approver */
        $approver = User::query()->find((int) $approverId);
        if ($approver === null || ! $this->userHasGmRole($approver, $branchId)) {
            throw new AuthorizationException('Unordered receipt deviation must be approved by the Owner/General Manager.');
        }
    }

    /**
     * @param  array<int, int>  $receivedCasesByProductId
     */
    public function recordReceivingProgress(int $purchaseOrderId, array $receivedCasesByProductId): PurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrderId, $receivedCasesByProductId): PurchaseOrder {
            /** @var PurchaseOrder $po */
            $po = PurchaseOrder::withoutGlobalScopes()->with('lines')->lockForUpdate()->findOrFail($purchaseOrderId);

            $allReceived = true;
            $anyReceived = false;

            foreach ($po->lines as $line) {
                $added = $receivedCasesByProductId[$line->product_id] ?? 0;
                if ($added > 0) {
                    $line->forceFill(['received_cases' => $line->received_cases + $added])->save();
                }

                $target = $line->confirmed_cases ?? $line->qty_cases;
                if ($line->received_cases > 0) {
                    $anyReceived = true;
                }
                if ($line->received_cases < $target) {
                    $allReceived = false;
                }
            }

            if ($anyReceived) {
                $po->forceFill([
                    'status' => $allReceived ? PurchaseOrder::STATUS_RECEIVED : PurchaseOrder::STATUS_PARTLY_RECEIVED,
                ])->save();
            }

            return $po->refresh()->load('lines');
        });
    }

    private function isOrderUnusual(PurchaseOrder $po): bool
    {
        $thresholdPct = $this->settingInt('unusual_order_pct', $po->branch_id, self::DEFAULT_UNUSUAL_ORDER_PCT);
        $multiplier = BigDecimal::of(100 + $thresholdPct)->dividedBy(100, 4, RoundingMode::HalfUp);

        foreach ($po->lines as $line) {
            $avg = DB::table('purchase_order_lines')
                ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_lines.purchase_order_id')
                ->where('purchase_orders.branch_id', $po->branch_id)
                ->where('purchase_orders.id', '!=', $po->id)
                ->whereNotIn('purchase_orders.status', [PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_CANCELLED])
                ->where('purchase_order_lines.product_id', $line->product_id)
                ->avg('purchase_order_lines.qty_cases');

            if ($avg === null) {
                continue;
            }

            $limit = BigDecimal::of((string) $avg)->multipliedBy($multiplier);
            if (BigDecimal::of($line->qty_cases)->isGreaterThan($limit)) {
                return true;
            }
        }

        return false;
    }

    private function exceedsLargeOrderValue(int $branchId, BigDecimal $totalInclVat): bool
    {
        try {
            $threshold = $this->settings->get('large_order_value', $branchId);
            if ($threshold !== null && (is_int($threshold) || is_string($threshold))) {
                return $totalInclVat->isGreaterThan(Rounding::money($threshold));
            }
        } catch (InvalidArgumentException) {
            // Setting not configured
        }

        return false;
    }

    private function userHasGmRole(User $user, int $branchId): bool
    {
        return DB::table('role_assignments')
            ->join('roles', 'roles.id', '=', 'role_assignments.role_id')
            ->where('role_assignments.user_id', $user->id)
            ->where('roles.name', 'Owner/General Manager')
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('role_assignments.branch_id')
                    ->orWhere('role_assignments.branch_id', $branchId);
            })
            ->exists();
    }

    private function resolveApprovedComponentPrice(int $productId, string $asOf): BigDecimal
    {
        $val = DB::table('price_components')
            ->where('product_id', $productId)
            ->whereNotNull('approved_by')
            ->whereDate('effective_from', '<=', $asOf)
            ->where(static function ($q) use ($asOf): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $asOf);
            })
            ->orderByDesc('effective_from')
            ->value('bottler_unit_price');

        return is_string($val) || is_int($val) ? Rounding::unitPrice($val) : BigDecimal::of('0.0000');
    }

    private function resolveApprovedServiceCharge(int $productId, string $asOf): BigDecimal
    {
        $val = DB::table('price_components')
            ->where('product_id', $productId)
            ->whereNotNull('approved_by')
            ->whereDate('effective_from', '<=', $asOf)
            ->where(static function ($q) use ($asOf): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $asOf);
            })
            ->orderByDesc('effective_from')
            ->value('service_charge_per_case');

        return is_string($val) || is_int($val) ? Rounding::money($val) : BigDecimal::of('0.00');
    }

    private function productExciseCode(int $productId): string
    {
        $code = DB::table('products')
            ->join('excise_classes', 'excise_classes.id', '=', 'products.excise_class_id')
            ->where('products.id', $productId)
            ->value('excise_classes.code');

        return is_string($code) ? $code : 'NONE';
    }

    private function settingDecimal(string $key, int $branchId, string $fallback): BigDecimal
    {
        try {
            $val = $this->settings->get($key, $branchId);
            if (is_int($val) || is_string($val)) {
                return BigDecimal::of($val);
            }
        } catch (InvalidArgumentException) {
            // Fall through
        }

        return BigDecimal::of($fallback);
    }

    private function settingInt(string $key, int $branchId, int $fallback): int
    {
        try {
            $val = $this->settings->get($key, $branchId);
            if (is_numeric($val)) {
                return (int) $val;
            }
        } catch (InvalidArgumentException) {
            // Fall through
        }

        return $fallback;
    }
}
