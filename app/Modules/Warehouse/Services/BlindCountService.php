<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\SeparationOfDutiesContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Contracts\SodActions;
use App\Modules\Empties\Contracts\EmptiesServiceContract;
use App\Modules\Warehouse\Contracts\BlindCountServiceContract;
use App\Modules\Warehouse\Models\CountLine;
use App\Modules\Warehouse\Models\CountSession;
use App\Modules\Warehouse\Models\Investigation;
use App\Support\Qty;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class BlindCountService implements BlindCountServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly SeparationOfDutiesContract $sod,
        private readonly SettingsContract $settings,
    ) {}

    public function blindSheetPayload(CountSession $session, User $viewer): array
    {
        if (! $this->access->can($viewer, 'warehouse.counts.view', $session->branch_id)) {
            throw new AuthorizationException('You do not have permission to view stock counts.');
        }

        $session->loadMissing(['lines.location', 'lines.batch', 'zone']);

        $productIds = $session->lines->pluck('product_id')->filter()->unique()->values()->all();
        $products = DB::table('products')
            ->whereIn('id', $productIds)
            ->get(['id', 'code', 'name', 'units_per_case'])
            ->keyBy('id');

        $returnableItemIds = $session->lines->pluck('returnable_item_id')->filter()->unique()->values()->all();
        $returnables = DB::table('returnable_items')
            ->whereIn('id', $returnableItemIds)
            ->get(['id', 'code', 'name', 'type'])
            ->keyBy('id');

        $openInvestigationLineIds = Investigation::withoutGlobalScopes()
            ->where('source_type', CountLine::class)
            ->whereIn('source_id', $session->lines->pluck('id')->all())
            ->whereIn('status', [Investigation::STATUS_OPEN, Investigation::STATUS_IN_PROGRESS])
            ->pluck('source_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        // Strictly NEVER include system_units or variance_units in the counter's blind sheet!
        return [
            'id' => $session->id,
            'count_no' => $session->count_no,
            'type' => $session->type,
            'planned_date' => $session->planned_date->toDateString(),
            'status' => $session->status,
            'zone_name' => $session->zone?->name,
            'lines' => $session->lines->map(static function (CountLine $line) use ($products, $returnables, $openInvestigationLineIds): array {
                $product = $line->product_id !== null ? $products->get($line->product_id) : null;
                $returnable = $line->returnable_item_id !== null ? $returnables->get($line->returnable_item_id) : null;

                return [
                    'id' => $line->id,
                    'is_empties_line' => $line->returnable_item_id !== null,
                    'returnable_item_id' => $line->returnable_item_id,
                    'product_id' => $line->product_id,
                    'product_code' => $product !== null ? (string) $product->code : ($returnable !== null ? (string) $returnable->code : null),
                    'product_name' => $product !== null ? (string) $product->name : ($returnable !== null ? (string) $returnable->name : null),
                    'units_per_case' => $returnable !== null ? 1 : ($product !== null ? max(1, (int) $product->units_per_case) : 24),
                    'batch_id' => $line->batch_id,
                    'batch_code' => $line->batch?->batch_code,
                    'location_id' => $line->location_id,
                    'location_code' => $line->location?->code,
                    'count1_cases' => $line->count1_cases,
                    'count1_loose' => $line->count1_loose,
                    'recount_cases' => $line->recount_cases,
                    'recount_loose' => $line->recount_loose,
                    'needs_recount' => in_array($line->id, $openInvestigationLineIds, true) && $line->recount_cases === null,
                    'reason_code' => $line->reason_code,
                    'notes' => $line->notes,
                ];
            })->values()->all(),
        ];
    }

    public function submitCount1(CountSession $session, array $lines, User $counter): CountSession
    {
        if (! $this->access->can($counter, 'warehouse.counts.create', $session->branch_id)
            && ! $this->access->can($counter, 'warehouse.counts.edit', $session->branch_id)) {
            throw new AuthorizationException('You do not have permission to perform stock counts.');
        }

        if (! in_array($session->status, [CountSession::STATUS_PLANNED, CountSession::STATUS_COUNTING], true)) {
            throw new DomainException("Count 1 can only be submitted when session is planned or counting (current: {$session->status}).");
        }

        if ($session->witness_user_id !== null && $session->witness_user_id === $counter->id) {
            throw new DomainException('The designated witness cannot be the counter.');
        }

        if ($lines === []) {
            throw new InvalidArgumentException('At least one counted line is required.');
        }

        $chainKey = "count:{$session->id}";

        return DB::transaction(function () use ($session, $lines, $counter, $chainKey): CountSession {
            // SoD Rule 5 (picker cannot be sole counter) & Rule 6 (counter cannot see system qty or post adjustment)
            $this->sod->assertAndRecord($counter, SodActions::PICK_COUNT, $chainKey, $session);
            $this->sod->assertAndRecord($counter, SodActions::COUNT_PERFORM, $chainKey, $session);

            $session->load('lines');

            foreach ($lines as $input) {
                $clientUuid = isset($input['client_uuid']) && trim((string) $input['client_uuid']) !== ''
                    ? trim((string) $input['client_uuid'])
                    : null;

                /** @var CountLine|null $line */
                $line = null;
                if ($clientUuid !== null) {
                    $line = $session->lines->firstWhere('client_uuid', $clientUuid);
                    if ($line !== null && $line->count1_cases !== null) {
                        // Idempotent replay by line UUID
                        continue;
                    }
                }

                if ($line === null) {
                    $line = $session->lines->firstWhere('id', (int) $input['line_id']);
                }

                if ($line === null) {
                    throw new InvalidArgumentException("Count line #{$input['line_id']} does not belong to session #{$session->id}.");
                }

                $cases = max(0, (int) $input['count1_cases']);
                $loose = max(0, (int) ($input['count1_loose'] ?? 0));

                $line->forceFill([
                    'count1_cases' => $cases,
                    'count1_loose' => $loose,
                    'counter_id' => $counter->id,
                    'notes' => isset($input['notes']) && trim((string) $input['notes']) !== '' ? trim((string) $input['notes']) : $line->notes,
                    'client_uuid' => $clientUuid ?? $line->client_uuid,
                ])->save();
            }

            $session->forceFill(['status' => CountSession::STATUS_COUNTING])->save();

            return $session->refresh()->load('lines');
        });
    }

    public function enterSystemQuantities(
        CountSession $session,
        User $officeUser,
        ?array $manualSystemUnitsByLineId = null,
    ): array {
        if (! $this->access->can($officeUser, 'warehouse.counts.edit', $session->branch_id)
            && ! $this->access->can($officeUser, 'warehouse.counts.approve', $session->branch_id)) {
            throw new AuthorizationException('You do not have permission to enter system quantities for stock counts.');
        }

        if ($session->status !== CountSession::STATUS_COUNTING) {
            throw new DomainException("System quantities can only be entered after counting is submitted (current status: {$session->status}).");
        }

        $session->load('lines');
        $hasUncounted = $session->lines->contains(static fn (CountLine $line): bool => $line->count1_cases === null);
        if ($hasUncounted) {
            throw new DomainException('All lines must have Count 1 submitted before system quantities can be entered.');
        }

        // SoD Rule 6: the counter cannot view or enter system quantity!
        $chainKey = "count:{$session->id}";
        $this->sod->assertAndRecord($officeUser, SodActions::COUNT_VIEW_SYSTEM_QTY, $chainKey, $session);

        $toleranceRaw = $this->settings->get('tolerance_count', $session->branch_id);
        $toleranceCases = is_numeric($toleranceRaw) ? BigDecimal::of((string) $toleranceRaw) : BigDecimal::of('0');

        $recountRequiredLineIds = [];
        $investigationsCreated = [];

        $ownerId = $this->resolveInvestigationOwnerId($session->branch_id, $officeUser->id);
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        $emptiesSystemByItemId = [];
        if (app()->bound(EmptiesServiceContract::class)) {
            foreach (app(EmptiesServiceContract::class)->depotCountLines($session->branch_id) as $el) {
                $emptiesSystemByItemId[$el['returnable_item_id']] = $el['system_qty'];
            }
        }

        DB::transaction(function () use (
            $session,
            $manualSystemUnitsByLineId,
            $toleranceCases,
            $ownerId,
            $now,
            $emptiesSystemByItemId,
            &$recountRequiredLineIds,
            &$investigationsCreated,
        ): void {
            foreach ($session->lines as $line) {
                $isEmpties = $line->returnable_item_id !== null;
                $unitsPerCase = $isEmpties
                    ? 1
                    : max(1, (int) (DB::table('products')->where('id', $line->product_id)->value('units_per_case') ?? 24));
                $countedUnits = Qty::fromCases(
                    (int) $line->count1_cases,
                    $unitsPerCase,
                    (int) ($line->count1_loose ?? 0),
                )->totalUnits();

                if ($manualSystemUnitsByLineId !== null && array_key_exists($line->id, $manualSystemUnitsByLineId)) {
                    $systemUnits = (int) $manualSystemUnitsByLineId[$line->id];
                } elseif ($isEmpties) {
                    $systemUnits = $emptiesSystemByItemId[$line->returnable_item_id] ?? 0;
                } else {
                    $q = DB::table('stock_balances')
                        ->where('branch_id', $session->branch_id)
                        ->where('product_id', $line->product_id);

                    if ($line->batch_id !== null) {
                        $q->where('batch_id', $line->batch_id);
                    }
                    if ($line->location_id !== null) {
                        $q->where('location_id', $line->location_id);
                    }

                    $systemUnits = (int) $q->sum('quantity_units');
                }

                // Variance = counted - system
                $varianceUnits = $countedUnits - $systemUnits;

                $line->forceFill([
                    'system_units' => $systemUnits,
                    'variance_units' => $varianceUnits,
                ])->save();

                $toleranceUnits = $toleranceCases->multipliedBy($unitsPerCase);
                if (BigDecimal::of(abs($varianceUnits))->isGreaterThan($toleranceUnits)) {
                    $recountRequiredLineIds[] = $line->id;

                    /** @var Investigation $inv */
                    $inv = Investigation::withoutGlobalScopes()->create([
                        'branch_id' => $session->branch_id,
                        'source_type' => $line->getMorphClass(),
                        'source_id' => $line->id,
                        'due_at' => $now->addHours(24),
                        'owner_id' => $ownerId,
                        'status' => Investigation::STATUS_OPEN,
                    ]);
                    $investigationsCreated[] = $inv->id;
                }
            }

            $session->forceFill([
                'status' => CountSession::STATUS_SYSTEM_ENTERED,
            ])->save();
        });

        return [
            'session_id' => $session->id,
            'status' => $session->refresh()->status,
            'recount_required_line_ids' => $recountRequiredLineIds,
            'investigations_created' => $investigationsCreated,
        ];
    }

    public function submitRecount(CountSession $session, array $lines, User $recounter): CountSession
    {
        if (! $this->access->can($recounter, 'warehouse.counts.create', $session->branch_id)
            && ! $this->access->can($recounter, 'warehouse.counts.edit', $session->branch_id)) {
            throw new AuthorizationException('You do not have permission to perform stock recounts.');
        }

        if (! in_array($session->status, [CountSession::STATUS_SYSTEM_ENTERED, CountSession::STATUS_REVIEWING], true)) {
            throw new DomainException("Recounts can only be submitted after system quantities are entered (current status: {$session->status}).");
        }

        if ($session->witness_user_id !== null && $session->witness_user_id === $recounter->id) {
            throw new DomainException('The designated witness cannot perform the recount.');
        }

        return DB::transaction(function () use ($session, $lines, $recounter): CountSession {
            $session->load('lines');

            foreach ($lines as $input) {
                /** @var CountLine|null $line */
                $line = $session->lines->firstWhere('id', (int) $input['line_id']);
                if ($line === null) {
                    throw new InvalidArgumentException("Count line #{$input['line_id']} not found in session #{$session->id}.");
                }

                // Second-person rule: recounter MUST be different from first counter
                if ($line->counter_id !== null && $line->counter_id === $recounter->id) {
                    throw new DomainException("Recount for line #{$line->id} must be performed by a second person different from the first counter.");
                }

                $reasonCode = isset($input['reason_code']) && trim((string) $input['reason_code']) !== ''
                    ? strtoupper(trim((string) $input['reason_code']))
                    : $line->reason_code;

                if ($reasonCode !== null) {
                    $this->assertValidStockCountReasonCode($reasonCode);
                }

                $unitsPerCase = max(1, (int) (DB::table('products')->where('id', $line->product_id)->value('units_per_case') ?? 24));
                $recountCases = max(0, (int) $input['recount_cases']);
                $recountLoose = max(0, (int) ($input['recount_loose'] ?? 0));
                $recountUnits = Qty::fromCases($recountCases, $unitsPerCase, $recountLoose)->totalUnits();

                $varianceUnits = $line->system_units !== null ? ($recountUnits - $line->system_units) : $line->variance_units;

                $line->forceFill([
                    'recount_cases' => $recountCases,
                    'recount_loose' => $recountLoose,
                    'recounter_id' => $recounter->id,
                    'variance_units' => $varianceUnits,
                    'reason_code' => $reasonCode,
                    'notes' => isset($input['notes']) && trim((string) $input['notes']) !== '' ? trim((string) $input['notes']) : $line->notes,
                ])->save();
            }

            $session->forceFill(['status' => CountSession::STATUS_REVIEWING])->save();

            return $session->refresh()->load('lines');
        });
    }

    public function assignReasonCode(CountLine $line, string $reasonCode, ?string $notes, User $user): CountLine
    {
        /** @var CountSession $session */
        $session = $line->session()->withoutGlobalScopes()->firstOrFail();

        if (! $this->access->can($user, 'warehouse.counts.edit', $session->branch_id)
            && ! $this->access->can($user, 'warehouse.counts.approve', $session->branch_id)) {
            throw new AuthorizationException('You do not have permission to assign count variance reason codes.');
        }

        $code = strtoupper(trim($reasonCode));
        $this->assertValidStockCountReasonCode($code);

        $line->forceFill([
            'reason_code' => $code,
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : $line->notes,
        ])->save();

        return $line->refresh();
    }

    public function resolveInvestigation(Investigation $investigation, string $findings, User $user): Investigation
    {
        if (! $this->access->can($user, 'warehouse.counts.edit', $investigation->branch_id)
            && ! $this->access->can($user, 'warehouse.counts.approve', $investigation->branch_id)) {
            throw new AuthorizationException('You do not have permission to resolve variance investigations.');
        }

        $trimmed = trim($findings);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Investigation findings are required to resolve an investigation.');
        }

        $investigation->forceFill([
            'status' => Investigation::STATUS_RESOLVED,
            'findings' => $trimmed,
            'resolved_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $investigation->refresh();
    }

    private function assertValidStockCountReasonCode(string $code): void
    {
        $exists = DB::table('reason_codes')
            ->where('type', 'stock_count')
            ->where('code', $code)
            ->where('is_active', true)
            ->exists();

        if (! $exists) {
            throw new InvalidArgumentException("Invalid or inactive stock_count reason code [{$code}]. Allowed active codes from Module 03: A-G.");
        }
    }

    private function resolveInvestigationOwnerId(int $branchId, int $fallbackUserId): int
    {
        $supervisorRoleId = DB::table('roles')->where('name', 'Warehouse Manager/Supervisor')->value('id');
        if (is_numeric($supervisorRoleId)) {
            $ownerId = DB::table('role_assignments')
                ->where('role_id', (int) $supervisorRoleId)
                ->where('branch_id', $branchId)
                ->value('user_id');

            if (is_numeric($ownerId)) {
                return (int) $ownerId;
            }
        }

        return $fallbackUserId;
    }
}
