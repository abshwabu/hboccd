<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Warehouse\Contracts\AdjustmentServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Events\StockAdjustmentPosted;
use App\Modules\Warehouse\Models\AdjustmentRequest;
use App\Modules\Warehouse\Models\AdjustmentRequestLine;
use App\Modules\Warehouse\Models\CountSession;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AdjustmentService implements AdjustmentServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
        private readonly SettingsContract $settings,
        private readonly StockServiceContract $stock,
    ) {}

    public function createAndRequest(array $header, array $lines, User $requester): AdjustmentRequest
    {
        $branchId = $header['branch_id'];

        if (! $this->access->can($requester, 'warehouse.counts.create', $branchId)
            && ! $this->access->can($requester, 'warehouse.stock.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to request stock adjustments.');
        }

        if ($lines === []) {
            throw new InvalidArgumentException('An adjustment request must have at least one line.');
        }

        $reason = trim($header['reason']);
        if ($reason === '') {
            throw new InvalidArgumentException('Adjustment reason is required.');
        }

        $gmLimitRaw = $this->settings->get('adjustment_gm_limit', $branchId);
        $gmLimit = is_numeric($gmLimitRaw) ? BigDecimal::of((string) $gmLimitRaw) : BigDecimal::of('0.00');

        return DB::transaction(function () use ($header, $lines, $requester, $branchId, $reason, $gmLimit): AdjustmentRequest {
            $branchCode = (string) (DB::table('branches')->where('id', $branchId)->value('code') ?? 'BR');
            $nextSeq = AdjustmentRequest::withoutGlobalScopes()->where('branch_id', $branchId)->count() + 1;
            $requestNo = sprintf('%s-ADJ-%06d', $branchCode, $nextSeq);

            /** @var AdjustmentRequest $request */
            $request = AdjustmentRequest::withoutGlobalScopes()->create([
                'request_no' => $requestNo,
                'branch_id' => $branchId,
                'count_session_id' => $header['count_session_id'] ?? null,
                'status' => AdjustmentRequest::STATUS_REQUESTED,
                'reason' => $reason,
                'independent_recount_ref' => isset($header['independent_recount_ref']) && trim((string) $header['independent_recount_ref']) !== ''
                    ? trim((string) $header['independent_recount_ref'])
                    : null,
                'explanation' => $header['explanation'] ?? null,
                'corrective_action' => $header['corrective_action'] ?? null,
                'total_value' => '0.00',
                'requires_gm_approval' => false,
                'requested_by' => $requester->id,
            ]);

            $totalValue = BigDecimal::of('0.00');

            $emptiesDeposits = [];
            if (app()->bound(EmptiesServiceContract::class)) {
                foreach (app(EmptiesServiceContract::class)->depotCountLines($branchId) as $el) {
                    $emptiesDeposits[$el['returnable_item_id']] = BigDecimal::of($el['deposit_etb']);
                }
            }

            foreach ($lines as $line) {
                $qtyDelta = (int) $line['qty_delta_units'];
                if ($qtyDelta === 0) {
                    throw new InvalidArgumentException('Adjustment line qty_delta_units cannot be zero.');
                }

                $returnableItemId = isset($line['returnable_item_id']) ? (int) $line['returnable_item_id'] : null;

                if ($returnableItemId !== null) {
                    $unitCostPerBaseUnit = $emptiesDeposits[$returnableItemId] ?? BigDecimal::of('0.0000');
                } else {
                    $unitCostPerBaseUnit = $this->lookupLandedCostPerUnit((int) ($line['product_id'] ?? 0));
                }

                $lineValue = Rounding::money($unitCostPerBaseUnit->multipliedBy(abs($qtyDelta)));
                $totalValue = $totalValue->plus($lineValue);

                AdjustmentRequestLine::query()->create([
                    'adjustment_request_id' => $request->id,
                    'product_id' => isset($line['product_id']) ? (int) $line['product_id'] : null,
                    'returnable_item_id' => $returnableItemId,
                    'batch_id' => isset($line['batch_id']) ? (int) $line['batch_id'] : null,
                    'location_id' => isset($line['location_id']) ? (int) $line['location_id'] : null,
                    'qty_delta_units' => $qtyDelta,
                    'unit_cost' => (string) Rounding::unitPrice($unitCostPerBaseUnit),
                    'line_value' => (string) $lineValue,
                ]);
            }

            $roundedTotal = Rounding::money($totalValue);
            $requiresGm = $gmLimit->isPositive() && $roundedTotal->isGreaterThan($gmLimit);

            $request->forceFill([
                'total_value' => (string) $roundedTotal,
                'requires_gm_approval' => $requiresGm,
            ])->save();

            // Record SoD Rule 6 (adjustment.request) on chain
            $chainKey = $this->chainKey($request);
            $this->sod->assertAndRecord($requester, SodActions::ADJUSTMENT_REQUEST, $chainKey, $request);

            return $request->refresh()->load('lines');
        });
    }

    public function approve(AdjustmentRequest $request, User $approver): AdjustmentRequest
    {
        if (! $this->access->can($approver, 'warehouse.counts.approve', $request->branch_id)
            && ! $this->access->can($approver, 'warehouse.stock.approve', $request->branch_id)) {
            throw new AuthorizationException('You do not have permission to approve stock adjustments.');
        }

        if ($request->status !== AdjustmentRequest::STATUS_REQUESTED) {
            throw new DomainException("Only requested adjustments can be approved (current status: {$request->status}).");
        }

        // SoD: requester cannot approve
        if ($request->requested_by === $approver->id) {
            throw new DomainException('SoD Rule 6: The requester cannot approve their own stock adjustment.');
        }

        $chainKey = $this->chainKey($request);
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        if ($request->approved_by === null) {
            // First manager approval (Warehouse Manager / Operations Manager / GM)
            $this->sod->assertAndRecord($approver, SodActions::ADJUSTMENT_APPROVE, $chainKey, $request);

            $request->forceFill([
                'approved_by' => $approver->id,
                'approved_at' => $now,
            ]);

            if (! $request->requires_gm_approval || $this->userHasGmRole($approver, $request->branch_id)) {
                if ($request->requires_gm_approval) {
                    $request->forceFill([
                        'gm_approved_by' => $approver->id,
                        'gm_approved_at' => $now,
                    ]);
                }
                $request->forceFill(['status' => AdjustmentRequest::STATUS_APPROVED]);
            }

            $request->save();

            return $request->refresh();
        }

        // Second step: GM approval required when total_value > adjustment_gm_limit
        if ($request->requires_gm_approval && $request->gm_approved_by === null) {
            if (! $this->userHasGmRole($approver, $request->branch_id)) {
                throw new AuthorizationException('Adjustments exceeding adjustment_gm_limit require Owner/General Manager approval.');
            }

            $request->forceFill([
                'gm_approved_by' => $approver->id,
                'gm_approved_at' => $now,
                'status' => AdjustmentRequest::STATUS_APPROVED,
            ])->save();

            return $request->refresh();
        }

        return $request;
    }

    public function reject(AdjustmentRequest $request, string $reason, User $approver): AdjustmentRequest
    {
        if (! $this->access->can($approver, 'warehouse.counts.approve', $request->branch_id)
            && ! $this->access->can($approver, 'warehouse.stock.approve', $request->branch_id)) {
            throw new AuthorizationException('You do not have permission to reject stock adjustments.');
        }

        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Rejection reason is required.');
        }

        $request->forceFill([
            'status' => AdjustmentRequest::STATUS_REJECTED,
            'rejection_reason' => $trimmed,
        ])->save();

        return $request->refresh();
    }

    public function post(AdjustmentRequest $request, User $poster): AdjustmentRequest
    {
        if (! $this->access->can($poster, 'warehouse.counts.post', $request->branch_id)
            && ! $this->access->can($poster, 'warehouse.stock.post', $request->branch_id)) {
            throw new AuthorizationException('You do not have permission to post stock adjustments.');
        }

        if ($request->status !== AdjustmentRequest::STATUS_APPROVED) {
            throw new DomainException("Adjustment must be fully approved before posting (current status: {$request->status}).");
        }

        if ($request->requires_gm_approval && $request->gm_approved_by === null) {
            throw new AuthorizationException('Adjustment exceeding adjustment_gm_limit cannot be posted without General Manager approval.');
        }

        // Strict 3-way SoD: requester, approver, and poster MUST be 3 distinct users
        if ($poster->id === $request->requested_by) {
            throw new DomainException('SoD Rule 6: The requester cannot post the stock adjustment.');
        }
        if ($poster->id === $request->approved_by) {
            throw new DomainException('SoD Rule 6: The approver cannot post the stock adjustment.');
        }

        // Counter on linked count_session cannot post the adjustment
        if ($request->count_session_id !== null) {
            $wasCounter = DB::table('count_lines')
                ->where('session_id', $request->count_session_id)
                ->where(static function ($q) use ($poster): void {
                    $q->where('counter_id', $poster->id)->orWhere('recounter_id', $poster->id);
                })
                ->exists();

            if ($wasCounter) {
                throw new DomainException('SoD Rule 6: A stock counter cannot post the resulting stock adjustment.');
            }
        }

        $chainKey = $this->chainKey($request);

        return DB::transaction(function () use ($request, $poster, $chainKey): AdjustmentRequest {
            $this->sod->assertAndRecord($poster, SodActions::ADJUSTMENT_POST, $chainKey, $request);

            $request->load('lines');
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $docRef = StockDocumentRef::fromModel($request, $request->request_no, $poster, $request->reason, $now);

            $eventLines = [];
            foreach ($request->lines as $line) {
                if ($line->returnable_item_id !== null) {
                    app(EmptiesServiceContract::class)->adjustFromCount(
                        branchId: $request->branch_id,
                        returnableItemId: $line->returnable_item_id,
                        qtyDelta: $line->qty_delta_units,
                        document: $request,
                        documentNo: $request->request_no,
                        user: $poster,
                        notes: $request->reason,
                    );
                } elseif ($line->qty_delta_units > 0) {
                    $this->stock->receive(
                        productId: (int) $line->product_id,
                        batchId: (int) $line->batch_id,
                        locationId: (int) $line->location_id,
                        qty: $line->qty_delta_units,
                        status: StockStatus::AVAILABLE,
                        document: $docRef,
                    );
                } else {
                    $this->stock->issue(
                        productId: (int) $line->product_id,
                        batchId: (int) $line->batch_id,
                        locationId: (int) $line->location_id,
                        qty: abs($line->qty_delta_units),
                        document: $docRef,
                        fromStatus: StockStatus::AVAILABLE,
                    );
                }

                $eventLines[] = [
                    'product_id' => (int) ($line->product_id ?? 0),
                    'batch_id' => (int) ($line->batch_id ?? 0),
                    'location_id' => (int) ($line->location_id ?? 0),
                    'qty_delta_units' => $line->qty_delta_units,
                    'line_value' => $line->line_value,
                ];
            }

            $request->post($poster);

            if ($request->count_session_id !== null) {
                CountSession::withoutGlobalScopes()
                    ->where('id', $request->count_session_id)
                    ->update(['status' => CountSession::STATUS_CLOSED]);
            }

            StockAdjustmentPosted::dispatch(
                $request->branch_id,
                $poster->id,
                $request->id,
                $request->request_no,
                $request->reason,
                $request->total_value,
                $eventLines,
            );

            return $request->refresh()->load('lines');
        });
    }

    private function chainKey(AdjustmentRequest $request): string
    {
        return $request->count_session_id !== null
            ? "count:{$request->count_session_id}"
            : "adjustment:{$request->id}";
    }

    private function lookupLandedCostPerUnit(int $productId): BigDecimal
    {
        $unitsPerCase = max(1, (int) (DB::table('products')->where('id', $productId)->value('units_per_case') ?? 24));
        $pc = DB::table('price_components')
            ->where('product_id', $productId)
            ->orderByDesc('effective_from')
            ->first(['bottler_unit_price', 'service_charge_per_case']);

        if ($pc === null) {
            return BigDecimal::of('0.0000');
        }

        $caseCost = BigDecimal::of((string) $pc->bottler_unit_price)
            ->plus(BigDecimal::of((string) ($pc->service_charge_per_case ?? '0')));

        return $caseCost->dividedBy($unitsPerCase, 4, RoundingMode::HalfUp);
    }

    private function userHasGmRole(User $user, int $branchId): bool
    {
        $gmRoleId = DB::table('roles')->where('name', 'Owner/General Manager')->value('id');
        if (! is_numeric($gmRoleId)) {
            return false;
        }

        return DB::table('role_assignments')
            ->where('user_id', $user->id)
            ->where('role_id', (int) $gmRoleId)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->exists();
    }
}
