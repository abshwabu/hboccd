<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Purchasing\Contracts\ClaimServiceContract;
use App\Modules\Warehouse\Contracts\QuarantineAndRecallServiceContract;
use App\Modules\Warehouse\Contracts\StockServiceContract;
use App\Modules\Warehouse\DTOs\StockDocumentRef;
use App\Modules\Warehouse\DTOs\StockStatus;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\DestructionCertificate;
use App\Modules\Warehouse\Models\QuarantineCase;
use App\Modules\Warehouse\Notifications\WarehouseAlertNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class QuarantineAndRecallService implements QuarantineAndRecallServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly StockServiceContract $stock,
        private readonly ClaimServiceContract $claims,
        private readonly NotificationServiceContract $notifications,
    ) {}

    public function openQuarantineCase(
        int $branchId,
        string $source,
        int $productId,
        int $batchId,
        int $qtyUnits,
        int $locationId,
        ?string $notes,
        User $user,
    ): QuarantineCase {
        if ($qtyUnits <= 0) {
            throw new InvalidArgumentException('Quarantine quantity must be positive.');
        }

        $branchCode = (string) (DB::table('branches')->where('id', $branchId)->value('code') ?? 'BR');
        $nextSeq = QuarantineCase::withoutGlobalScopes()->where('branch_id', $branchId)->count() + 1;
        $caseNo = sprintf('%s-QRN-%06d', $branchCode, $nextSeq);

        /** @var QuarantineCase $case */
        $case = QuarantineCase::withoutGlobalScopes()->create([
            'case_no' => $caseNo,
            'branch_id' => $branchId,
            'source' => $source,
            'product_id' => $productId,
            'batch_id' => $batchId,
            'qty_units' => $qtyUnits,
            'location_id' => $locationId,
            'status' => QuarantineCase::STATUS_OPEN,
            'notes' => $notes,
        ]);

        return $case;
    }

    public function decideQuarantineCase(
        QuarantineCase $case,
        string $decision,
        User $qualityOfficer,
        ?string $notes = null,
        ?int $supplierId = null,
    ): QuarantineCase {
        if (! $this->userHasQualityOrGmRole($qualityOfficer, $case->branch_id)) {
            throw new AuthorizationException('Only a Quality and Safety Officer (or General Manager) can decide a quarantine case.');
        }

        if ($case->status !== QuarantineCase::STATUS_OPEN) {
            throw new DomainException("Quarantine case {$case->case_no} is already {$case->status}.");
        }

        $allowed = [QuarantineCase::DECISION_RESTOCK, QuarantineCase::DECISION_CLAIM, QuarantineCase::DECISION_DESTROY];
        if (! in_array($decision, $allowed, true)) {
            throw new InvalidArgumentException("Invalid quarantine decision [{$decision}].");
        }

        return DB::transaction(function () use ($case, $decision, $qualityOfficer, $notes, $supplierId): QuarantineCase {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $claimId = null;
            $certId = null;
            $nextStatus = QuarantineCase::STATUS_DECIDED;

            if ($decision === QuarantineCase::DECISION_RESTOCK) {
                /** @var Batch $batch */
                $batch = Batch::query()->findOrFail($case->batch_id);
                if ($batch->isExpired($now) || $batch->isBlocked()) {
                    throw new DomainException("Batch {$batch->batch_code} is expired or blocked and cannot be restocked to available.");
                }

                $docRef = StockDocumentRef::fromModel($case, $case->case_no, $qualityOfficer, 'Quarantine restock', $now);
                $this->stock->changeStatus(
                    productId: $case->product_id,
                    batchId: $case->batch_id,
                    locationId: $case->location_id,
                    fromStatus: StockStatus::QUARANTINE,
                    toStatus: StockStatus::AVAILABLE,
                    qty: $case->qty_units,
                    document: $docRef,
                );

                $mainLocationId = $this->resolveZoneLocationId($case->branch_id, 'main');
                if ($mainLocationId !== null && $mainLocationId !== $case->location_id) {
                    $this->stock->transfer(
                        productId: $case->product_id,
                        batchId: $case->batch_id,
                        fromLocationId: $case->location_id,
                        toLocationId: $mainLocationId,
                        qty: $case->qty_units,
                        document: $docRef,
                        status: StockStatus::AVAILABLE,
                    );
                }
                $nextStatus = QuarantineCase::STATUS_CLOSED;
            } elseif ($decision === QuarantineCase::DECISION_CLAIM) {
                $resolvedSupplierId = $supplierId
                    ?? (int) (DB::table('suppliers')->where('code', 'EABSC')->value('id') ?? 0);

                if ($resolvedSupplierId <= 0) {
                    throw new DomainException('Supplier ID is required to create a claim from a quarantine case.');
                }

                $unitsPerCase = max(1, (int) (DB::table('products')->where('id', $case->product_id)->value('units_per_case') ?? 24));
                $cases = max(1, intdiv($case->qty_units, $unitsPerCase));
                $batchCode = (string) (DB::table('batches')->where('id', $case->batch_id)->value('batch_code') ?? '');

                $claim = $this->claims->createFromDiscrepancy(
                    branchId: $case->branch_id,
                    supplierId: $resolvedSupplierId,
                    claimType: 'quality',
                    amount: '0.00',
                    deliveryDate: $now->toDateString(),
                    grnId: null,
                    poId: null,
                    supplierInvoiceId: null,
                    productId: $case->product_id,
                    qtyCases: $cases,
                    batchCodes: $batchCode !== '' ? [$batchCode] : [],
                    user: $qualityOfficer,
                    notes: "Quarantine case {$case->case_no}: ".($notes ?? ''),
                );
                $claimId = $claim->id;
            } else {
                // destroy -> open draft DestructionCertificate
                /** @var Batch $batch */
                $batch = Batch::query()->findOrFail($case->batch_id);
                $reason = $batch->isExpired($now)
                    ? DestructionCertificate::REASON_EXPIRED
                    : ($batch->isBlocked() ? DestructionCertificate::REASON_RECALLED : DestructionCertificate::REASON_DAMAGED);

                $cert = $this->createDestructionCertificate(
                    branchId: $case->branch_id,
                    reason: $reason,
                    lines: [[
                        'product_id' => $case->product_id,
                        'batch_id' => $case->batch_id,
                        'location_id' => $case->location_id,
                        'qty_units' => $case->qty_units,
                        'from_status' => StockStatus::QUARANTINE,
                    ]],
                    notes: "Opened from quarantine case {$case->case_no}",
                    user: $qualityOfficer,
                );
                $certId = $cert->id;
            }

            $case->forceFill([
                'status' => $nextStatus,
                'decision' => $decision,
                'decided_by' => $qualityOfficer->id,
                'decided_at' => $now,
                'claim_id' => $claimId,
                'destruction_certificate_id' => $certId,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $case->notes,
            ])->save();

            return $case->refresh();
        });
    }

    public function createDestructionCertificate(
        int $branchId,
        string $reason,
        array $lines,
        ?string $notes,
        User $user,
    ): DestructionCertificate {
        $allowedReasons = [
            DestructionCertificate::REASON_EXPIRED,
            DestructionCertificate::REASON_DAMAGED,
            DestructionCertificate::REASON_RECALLED,
        ];

        if (! in_array($reason, $allowedReasons, true)) {
            throw new InvalidArgumentException("Invalid destruction reason [{$reason}].");
        }

        if ($lines === []) {
            throw new InvalidArgumentException('Destruction certificate must include at least one stock line.');
        }

        $branchCode = (string) (DB::table('branches')->where('id', $branchId)->value('code') ?? 'BR');
        $nextSeq = DestructionCertificate::withoutGlobalScopes()->where('branch_id', $branchId)->count() + 1;
        $certNo = sprintf('%s-DST-%06d', $branchCode, $nextSeq);

        /** @var DestructionCertificate $cert */
        $cert = DestructionCertificate::withoutGlobalScopes()->create([
            'cert_no' => $certNo,
            'branch_id' => $branchId,
            'reason' => $reason,
            'lines' => $lines,
            'status' => DestructionCertificate::STATUS_DRAFT,
            'notes' => $notes,
        ]);

        return $cert;
    }

    public function signAndPostDestruction(
        DestructionCertificate $certificate,
        User $witness1,
        User $witness2,
        User $poster,
    ): DestructionCertificate {
        if ($certificate->status === DestructionCertificate::STATUS_POSTED) {
            throw new DomainException("Destruction certificate {$certificate->cert_no} is already posted.");
        }

        // Two DIFFERENT authorised witnesses are mandatory
        if ($witness1->id === $witness2->id) {
            throw new DomainException('Destruction certificate requires two different authorised witnesses.');
        }

        if (! $this->isAuthorisedDestructionWitness($witness1, $certificate->branch_id)
            || ! $this->isAuthorisedDestructionWitness($witness2, $certificate->branch_id)) {
            throw new AuthorizationException('Both destruction witnesses must hold an authorised management/quality/finance role.');
        }

        return DB::transaction(function () use ($certificate, $witness1, $witness2, $poster): DestructionCertificate {
            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $docRef = StockDocumentRef::fromModel($certificate, $certificate->cert_no, $poster, "Destruction ({$certificate->reason})", $now);

            foreach ($certificate->lines as $line) {
                $fromStatus = $line['from_status'] ?? StockStatus::QUARANTINE;

                $this->stock->changeStatus(
                    productId: (int) $line['product_id'],
                    batchId: (int) $line['batch_id'],
                    locationId: (int) $line['location_id'],
                    fromStatus: $fromStatus,
                    toStatus: StockStatus::WRITTEN_OFF,
                    qty: (int) $line['qty_units'],
                    document: $docRef,
                );
            }

            $certificate->forceFill([
                'witness1_id' => $witness1->id,
                'witness2_id' => $witness2->id,
                'signed_at' => $now,
            ])->save();

            $certificate->post($poster);

            QuarantineCase::withoutGlobalScopes()
                ->where('destruction_certificate_id', $certificate->id)
                ->update(['status' => QuarantineCase::STATUS_CLOSED]);

            return $certificate->refresh();
        });
    }

    public function moveExpiredStockToHold(int $branchId, ?CarbonInterface $asOf = null): int
    {
        $today = $asOf !== null
            ? CarbonImmutable::instance($asOf)->setTimezone('Africa/Addis_Ababa')->toDateString()
            : CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();

        $expiredHoldLocId = $this->resolveZoneLocationId($branchId, 'expired_hold')
            ?? $this->resolveZoneLocationId($branchId, 'quarantine');

        if ($expiredHoldLocId === null) {
            return 0;
        }

        $expiredRows = DB::table('stock_balances')
            ->join('batches', 'batches.id', '=', 'stock_balances.batch_id')
            ->where('stock_balances.branch_id', $branchId)
            ->where('stock_balances.status', StockStatus::AVAILABLE)
            ->where('stock_balances.quantity_units', '>', 0)
            ->where('batches.expiry_date', '<=', $today)
            ->get([
                'stock_balances.product_id',
                'stock_balances.batch_id',
                'stock_balances.location_id',
                'stock_balances.quantity_units',
            ]);

        $movedUnits = 0;
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        foreach ($expiredRows as $row) {
            $qty = (int) $row->quantity_units;
            $docRef = new StockDocumentRef(
                documentType: 'expired_hold_sweep',
                documentId: (int) $row->batch_id,
                documentNo: "EXP-HOLD-{$today}",
                userId: null,
                reason: 'Nightly expired stock isolation to expired_hold',
                postedAt: $now,
            );

            $this->stock->changeStatus(
                productId: (int) $row->product_id,
                batchId: (int) $row->batch_id,
                locationId: (int) $row->location_id,
                fromStatus: StockStatus::AVAILABLE,
                toStatus: StockStatus::QUARANTINE,
                qty: $qty,
                document: $docRef,
            );

            if ((int) $row->location_id !== $expiredHoldLocId) {
                $this->stock->transfer(
                    productId: (int) $row->product_id,
                    batchId: (int) $row->batch_id,
                    fromLocationId: (int) $row->location_id,
                    toLocationId: $expiredHoldLocId,
                    qty: $qty,
                    document: $docRef,
                    status: StockStatus::QUARANTINE,
                );
            }

            $movedUnits += $qty;
        }

        if ($movedUnits > 0) {
            $recipients = $this->usersWithRoles($branchId, ['Warehouse Manager/Supervisor', 'Quality and Safety Officer', 'Owner/General Manager']);
            if ($recipients->isNotEmpty()) {
                $this->notifications->send(
                    $recipients,
                    new WarehouseAlertNotification(
                        title: 'Expired Stock Moved to Expired Hold',
                        body: "{$movedUnits} expired base units were automatically isolated to the expired_hold zone on {$today}.",
                        alertType: 'expired_hold',
                        data: ['branch_id' => $branchId, 'moved_units' => $movedUnits, 'date' => $today],
                    ),
                );
            }
        }

        return $movedUnits;
    }

    public function recallBatch(int $batchId, string $reason, User $actor): array
    {
        if (! $this->access->can($actor, 'warehouse.stock.approve')
            && ! $this->userHasQualityOrGmRole($actor, null)) {
            throw new AuthorizationException('You do not have permission to initiate a batch recall.');
        }

        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Recall reason is required.');
        }

        /** @var Batch $batch */
        $batch = Batch::query()->findOrFail($batchId);

        $isolatedUnits = 0;

        DB::transaction(function () use ($batch, $trimmed, $actor, &$isolatedUnits): void {
            if (! $batch->isBlocked()) {
                $batch->block($trimmed);
            }

            $now = CarbonImmutable::now('Africa/Addis_Ababa');
            $availableBalances = DB::table('stock_balances')
                ->where('batch_id', $batch->id)
                ->where('status', StockStatus::AVAILABLE)
                ->where('quantity_units', '>', 0)
                ->get(['branch_id', 'product_id', 'location_id', 'quantity_units']);

            foreach ($availableBalances as $bal) {
                $qty = (int) $bal->quantity_units;
                $docRef = StockDocumentRef::fromModel($batch, "RECALL-{$batch->batch_code}", $actor, "Batch recall: {$trimmed}", $now);

                $this->stock->changeStatus(
                    productId: (int) $bal->product_id,
                    batchId: $batch->id,
                    locationId: (int) $bal->location_id,
                    fromStatus: StockStatus::AVAILABLE,
                    toStatus: StockStatus::QUARANTINE,
                    qty: $qty,
                    document: $docRef,
                );

                $quarLocId = $this->resolveZoneLocationId((int) $bal->branch_id, 'quarantine');
                if ($quarLocId !== null && $quarLocId !== (int) $bal->location_id) {
                    $this->stock->transfer(
                        productId: (int) $bal->product_id,
                        batchId: $batch->id,
                        fromLocationId: (int) $bal->location_id,
                        toLocationId: $quarLocId,
                        qty: $qty,
                        document: $docRef,
                        status: StockStatus::QUARANTINE,
                    );
                }

                $isolatedUnits += $qty;
            }
        });

        // Trace all outbound documents that issued this batch in stock_ledger (excluding recall's own isolation rows)
        $outboundRows = DB::table('stock_ledger')
            ->where('batch_id', $batch->id)
            ->where('qty_delta_units', '<', 0)
            ->where('status', StockStatus::AVAILABLE)
            ->where('document_type', '!=', Batch::class)
            ->orderBy('posted_at')
            ->get(['document_type', 'document_id', 'document_no', 'qty_delta_units', 'posted_at', 'reason']);

        $affectedDocuments = [];
        foreach ($outboundRows as $row) {
            $customerName = null;
            $routeName = null;

            // If document_type references a customer directly (or metadata/reason embeds customer), resolve gracefully
            if (str_contains(strtolower((string) $row->document_type), 'customer')) {
                $cust = DB::table('customers')->where('id', (int) $row->document_id)->first(['name', 'route_id']);
                if ($cust !== null) {
                    $customerName = (string) $cust->name;
                    if ($cust->route_id !== null) {
                        $routeName = (string) (DB::table('routes')->where('id', (int) $cust->route_id)->value('name') ?? '');
                    }
                }
            }

            $affectedDocuments[] = [
                'document_type' => (string) $row->document_type,
                'document_id' => (int) $row->document_id,
                'document_no' => $row->document_no !== null ? (string) $row->document_no : null,
                'qty_units' => abs((int) $row->qty_delta_units),
                'posted_at' => $row->posted_at !== null ? (string) $row->posted_at : null,
                'customer_name' => $customerName,
                'route_name' => $routeName !== '' ? $routeName : null,
            ];
        }

        return [
            'batch_id' => $batch->id,
            'batch_code' => $batch->batch_code,
            'isolated_units' => $isolatedUnits,
            'affected_documents' => $affectedDocuments,
        ];
    }

    private function resolveZoneLocationId(int $branchId, string $zoneType): ?int
    {
        $id = DB::table('locations')
            ->join('zones', 'zones.id', '=', 'locations.zone_id')
            ->where('locations.branch_id', $branchId)
            ->where('zones.type', $zoneType)
            ->where('locations.status', 'active')
            ->whereNull('locations.archived_at')
            ->orderBy('locations.pick_priority')
            ->value('locations.id');

        return is_numeric($id) ? (int) $id : null;
    }

    private function userHasQualityOrGmRole(User $user, ?int $branchId): bool
    {
        return $this->userHasAnyRole($user, ['Quality and Safety Officer', 'Owner/General Manager'], $branchId);
    }

    private function isAuthorisedDestructionWitness(User $user, int $branchId): bool
    {
        return $this->userHasAnyRole(
            $user,
            ['Owner/General Manager', 'Operations Manager', 'Warehouse Manager/Supervisor', 'Quality and Safety Officer', 'Finance/Accountant'],
            $branchId,
        );
    }

    /**
     * @param  list<string>  $roleNames
     */
    private function userHasAnyRole(User $user, array $roleNames, ?int $branchId): bool
    {
        $roleIds = DB::table('roles')->whereIn('name', $roleNames)->pluck('id')->all();
        if ($roleIds === []) {
            return false;
        }

        return DB::table('role_assignments')
            ->where('user_id', $user->id)
            ->whereIn('role_id', $roleIds)
            ->when($branchId !== null, static function ($q) use ($branchId): void {
                $q->where(static function ($inner) use ($branchId): void {
                    $inner->whereNull('branch_id')->orWhere('branch_id', $branchId);
                });
            })
            ->exists();
    }

    /**
     * @param  list<string>  $roleNames
     * @return Collection<int, User>
     */
    private function usersWithRoles(int $branchId, array $roleNames)
    {
        $roleIds = DB::table('roles')->whereIn('name', $roleNames)->pluck('id')->all();
        if ($roleIds === []) {
            return User::query()->whereRaw('1 = 0')->get();
        }

        $userIds = DB::table('role_assignments')
            ->whereIn('role_id', $roleIds)
            ->where(static function ($q) use ($branchId): void {
                $q->whereNull('branch_id')->orWhere('branch_id', $branchId);
            })
            ->pluck('user_id')
            ->unique()
            ->all();

        return User::query()->whereIn('id', $userIds)->get();
    }
}
