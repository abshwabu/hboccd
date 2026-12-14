<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Warehouse\Contracts\FefoAllocatorContract;
use App\Modules\Warehouse\Contracts\PickListServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\PickLine;
use App\Modules\Warehouse\Models\PickList;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PickListService implements PickListServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
        private readonly NotificationServiceContract $notifications,
        private readonly FefoAllocatorContract $fefo,
        private readonly StockServiceContract $stock,
    ) {}

    public function createPickList(
        int $branchId,
        string $sourceType,
        int $sourceId,
        array $items,
        User $creator,
        ?string $truckRouteRef = null,
        ?string $notes = null,
    ): PickList {
        if (! in_array($sourceType, PickList::SOURCE_TYPES, true)) {
            throw new InvalidArgumentException("Invalid pick list source_type [{$sourceType}].");
        }

        if ($items === []) {
            throw new InvalidArgumentException('A pick list must contain at least one item.');
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($branchId, $sourceType, $sourceId, $items, $creator, $truckRouteRef, $notes, $now): PickList {
            $branchCode = (string) (DB::table('branches')->where('id', $branchId)->value('code') ?? 'BR');
            $seq = PickList::withoutGlobalScopes()->where('branch_id', $branchId)->count() + 1;
            $pickNo = sprintf('PKL-%s-%s-%06d', $branchCode, $now->format('Y'), $seq);

            /** @var PickList $pickList */
            $pickList = PickList::withoutGlobalScopes()->create([
                'pick_no' => $pickNo,
                'branch_id' => $branchId,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'truck_route_ref' => $truckRouteRef,
                'status' => PickList::STATUS_CREATED,
                'created_by' => $creator->id,
                'notes' => $notes,
            ]);

            $rawLines = [];

            foreach ($items as $item) {
                $productId = (int) $item['product_id'];
                $qtyUnits = (int) $item['qty_units'];
                $dropSeq = max(1, (int) ($item['drop_sequence'] ?? 1));

                if ($qtyUnits <= 0) {
                    continue;
                }

                if (! empty($item['batch_id']) && ! empty($item['location_id'])) {
                    $rawLines[] = [
                        'product_id' => $productId,
                        'batch_id' => (int) $item['batch_id'],
                        'location_id' => (int) $item['location_id'],
                        'qty_units' => $qtyUnits,
                        'drop_sequence' => $dropSeq,
                    ];
                } else {
                    // Allocate FEFO via Module 04 FefoAllocator
                    $allocations = $this->fefo->allocate($productId, $qtyUnits, $branchId, ['as_of' => $now]);
                    foreach ($allocations as $alloc) {
                        $rawLines[] = [
                            'product_id' => $productId,
                            'batch_id' => $alloc->batchId,
                            'location_id' => $alloc->locationId,
                            'qty_units' => $alloc->qtyUnits,
                            'drop_sequence' => $dropSeq,
                        ];
                    }
                }
            }

            // Enrich with location_path (zone_code / pick_priority / location_code) and sort so picker walks one route
            $locationIds = array_values(array_unique(array_column($rawLines, 'location_id')));
            $locationPaths = DB::table('locations as l')
                ->leftJoin('zones as z', 'z.id', '=', 'l.zone_id')
                ->whereIn('l.id', $locationIds)
                ->get(['l.id', 'l.code as loc_code', 'l.pick_priority', 'z.code as zone_code'])
                ->mapWithKeys(static fn (object $row): array => [
                    (int) $row->id => sprintf(
                        '%s/%04d/%s',
                        (string) ($row->zone_code ?? 'ZZZ'),
                        (int) ($row->pick_priority ?? 9999),
                        (string) $row->loc_code,
                    ),
                ])
                ->all();

            foreach ($rawLines as &$rl) {
                $rl['location_path'] = $locationPaths[$rl['location_id']] ?? sprintf('ZZZ/9999/%06d', $rl['location_id']);
            }
            unset($rl);

            usort($rawLines, static fn (array $a, array $b): int => strcmp($a['location_path'], $b['location_path']));

            foreach ($rawLines as $rl) {
                PickLine::query()->create([
                    'pick_list_id' => $pickList->id,
                    'product_id' => $rl['product_id'],
                    'batch_id' => $rl['batch_id'],
                    'location_id' => $rl['location_id'],
                    'location_path' => $rl['location_path'],
                    'qty_units' => $rl['qty_units'],
                    'drop_sequence' => $rl['drop_sequence'],
                ]);
            }

            return $pickList->refresh()->load('lines');
        });
    }

    public function loadOrderLines(PickList $pickList): array
    {
        return PickLine::query()
            ->where('pick_list_id', $pickList->id)
            ->orderByDesc('drop_sequence')
            ->orderBy('location_path')
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function submitPick(PickList $pickList, array $pickedLines, User $picker): PickList
    {
        if (! $this->access->can($picker, 'warehouse.stock.view', $pickList->branch_id)) {
            throw new AuthorizationException('You do not have permission to pick stock.');
        }

        if (! in_array($pickList->status, [PickList::STATUS_CREATED, PickList::STATUS_PICKING], true)) {
            throw new DomainException("Pick list {$pickList->pick_no} cannot be picked in status [{$pickList->status}].");
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $chainKey = "pick:{$pickList->id}";

        return DB::transaction(function () use ($pickList, $pickedLines, $picker, $now, $chainKey): PickList {
            $this->sod->assertAndRecord($picker, SodActions::PICK_PERFORM, $chainKey, $pickList);

            $pickList->load('lines');
            $linesById = $pickList->lines->keyBy('id');
            $shortPicks = [];

            foreach ($pickedLines as $input) {
                /** @var PickLine|null $line */
                $line = $linesById->get((int) $input['line_id']);
                if ($line === null) {
                    throw new InvalidArgumentException("Pick line #{$input['line_id']} does not belong to pick list {$pickList->pick_no}.");
                }

                $pickedUnits = (int) $input['picked_units'];
                if ($pickedUnits < 0 || $pickedUnits > $line->qty_units) {
                    throw new InvalidArgumentException("Picked units ({$pickedUnits}) must be between 0 and allocated qty ({$line->qty_units}).");
                }

                $shortUnits = $line->qty_units - $pickedUnits;
                $shortReason = isset($input['short_reason']) && trim((string) $input['short_reason']) !== ''
                    ? strtoupper(trim((string) $input['short_reason']))
                    : null;

                if ($shortUnits > 0) {
                    if ($shortReason === null || ! in_array($shortReason, PickLine::SHORT_REASONS, true)) {
                        throw new InvalidArgumentException("Short-pick on line #{$line->id} requires a valid reason code (S, D, L, or O).");
                    }
                    $shortPicks[] = [
                        'product_id' => $line->product_id,
                        'short_units' => $shortUnits,
                        'short_reason' => $shortReason,
                    ];
                }

                $line->forceFill([
                    'picked_units' => $pickedUnits,
                    'short_reason' => $shortUnits > 0 ? $shortReason : null,
                    'notes' => $input['notes'] ?? $line->notes,
                ])->save();
            }

            $pickList->forceFill([
                'status' => PickList::STATUS_PICKED,
                'picker_id' => $picker->id,
                'picked_at' => $now,
            ])->save();

            // Propagate short-picks via contracts/notifications
            foreach ($shortPicks as $sp) {
                if ($pickList->source_type === PickList::SOURCE_SALES_ORDER && app()->bound(DepotSalesServiceContract::class)) {
                    app(DepotSalesServiceContract::class)->adjustForShortPick(
                        salesOrderId: $pickList->source_id,
                        productId: $sp['product_id'],
                        shortUnits: $sp['short_units'],
                        shortReason: $sp['short_reason'],
                        actor: $picker,
                    );
                } else {
                    $this->notifyDispatcherShortPick($pickList, $sp['product_id'], $sp['short_units'], $sp['short_reason']);
                }
            }

            return $pickList->refresh()->load('lines');
        });
    }

    public function verifyPick(PickList $pickList, array $verifiedLines, User $verifier): PickList
    {
        $canVerify = $this->access->can($verifier, 'warehouse.stock.approve', $pickList->branch_id)
            || $this->access->can($verifier, 'warehouse.stock.edit', $pickList->branch_id)
            || $this->access->can($verifier, 'receiving.goods_receipts.create', $pickList->branch_id);

        if (! $canVerify) {
            throw new AuthorizationException('Only a Storekeeper or Warehouse Supervisor may verify picked goods.');
        }

        if ($pickList->status !== PickList::STATUS_PICKED) {
            throw new DomainException("Pick list {$pickList->pick_no} must be in picked status before verification (current: {$pickList->status}).");
        }

        // SoD Rule 5: picker cannot verify their own pick and is never the only counter
        if ($pickList->picker_id === $verifier->id) {
            throw new DomainException('SoD Rule 5: The picker cannot verify their own pick list.');
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $chainKey = "pick:{$pickList->id}";

        return DB::transaction(function () use ($pickList, $verifiedLines, $verifier, $now, $chainKey): PickList {
            $this->sod->assertAndRecord($verifier, SodActions::PICK_VERIFY, $chainKey, $pickList);

            $pickList->load('lines');
            $linesById = $pickList->lines->keyBy('id');

            foreach ($verifiedLines as $input) {
                /** @var PickLine|null $line */
                $line = $linesById->get((int) $input['line_id']);
                if ($line === null) {
                    throw new InvalidArgumentException("Pick line #{$input['line_id']} does not belong to pick list {$pickList->pick_no}.");
                }

                $verifiedUnits = (int) $input['verified_units'];
                if ($verifiedUnits < 0 || $verifiedUnits > $line->qty_units) {
                    throw new InvalidArgumentException("Verified units ({$verifiedUnits}) out of range.");
                }

                $line->forceFill([
                    'verified_units' => $verifiedUnits,
                    'notes' => $input['notes'] ?? $line->notes,
                ])->save();
            }

            $pickList->forceFill([
                'status' => PickList::STATUS_VERIFIED,
                'verifier_id' => $verifier->id,
                'verified_at' => $now,
            ])->save();

            return $pickList->refresh()->load('lines');
        });
    }

    public function markLoaded(PickList $pickList, User $loader): PickList
    {
        if ($pickList->status !== PickList::STATUS_VERIFIED) {
            throw new DomainException("Pick list {$pickList->pick_no} must be verified before loading (current: {$pickList->status}).");
        }

        $pickList->forceFill(['status' => PickList::STATUS_LOADED])->save();

        return $pickList->refresh();
    }

    public function releasePickList(PickList $pickList, User $actor, bool $consumeReservations = true): PickList
    {
        if (! in_array($pickList->status, [PickList::STATUS_VERIFIED, PickList::STATUS_LOADED], true)) {
            throw new DomainException("Pick list {$pickList->pick_no} must be verified or loaded before release (current: {$pickList->status}).");
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($pickList, $actor, $consumeReservations, $now): PickList {
            $pickList->load('lines');

            if ($consumeReservations) {
                $docRef = StockDocumentRef::fromModel($pickList, $pickList->pick_no, $actor, 'Pick list vehicle release', $now);

                foreach ($pickList->lines as $line) {
                    $qtyToIssue = (int) ($line->verified_units ?? $line->picked_units ?? $line->qty_units);
                    if ($qtyToIssue <= 0) {
                        continue;
                    }

                    $this->stock->issue(
                        productId: $line->product_id,
                        batchId: $line->batch_id,
                        locationId: $line->location_id,
                        qty: $qtyToIssue,
                        document: $docRef,
                        fromStatus: StockStatus::RESERVED,
                    );
                }
            }

            $pickList->forceFill(['status' => PickList::STATUS_RELEASED])->save();

            return $pickList->refresh();
        });
    }

    private function notifyDispatcherShortPick(PickList $pickList, int $productId, int $shortUnits, string $reason): void
    {
        $roleIds = DB::table('roles')->whereIn('name', ['Dispatcher', 'Warehouse Manager/Supervisor'])->pluck('id')->all();
        $userIds = DB::table('role_assignments')
            ->whereIn('role_id', $roleIds)
            ->where(static function ($q) use ($pickList): void {
                $q->where('branch_id', $pickList->branch_id)->orWhereNull('branch_id');
            })
            ->pluck('user_id')
            ->unique()
            ->all();

        $recipients = User::query()->whereIn('id', $userIds)->get();
        if ($recipients->isNotEmpty()) {
            $this->notifications->notify(
                recipients: $recipients,
                title: "Short-pick on {$pickList->pick_no}",
                body: "Short-pick of {$shortUnits} units on product #{$productId} (reason: {$reason}) for {$pickList->source_type} #{$pickList->source_id}.",
                meta: ['pick_list_id' => $pickList->id, 'product_id' => $productId, 'short_units' => $shortUnits, 'short_reason' => $reason],
            );
        }
    }
}
