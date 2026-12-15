<?php

namespace App\Modules\Van\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Sales\Contracts\PromotionApplier;
use App\Modules\Van\Contracts\LoadSuggesterContract;
use App\Modules\Van\Contracts\VanTripServiceContract;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripBankDeposit;
use App\Modules\Van\Models\TripBreakage;
use App\Modules\Van\Models\TripExpense;
use App\Modules\Van\Models\TripFieldNote;
use App\Modules\Van\Models\TripIncident;
use App\Modules\Van\Models\TripLoadLine;
use App\Modules\Van\Models\TripTransfer;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VanTripService implements VanTripServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly DocumentNumberContract $numbers,
        private readonly SettingsContract $settings,
        private readonly NotificationServiceContract $notifications,
        private readonly LoadSuggesterContract $suggester,
        private readonly PromotionApplier $promotions,
    ) {}

    public function morningCheckIn(int $branchId, int $routeId, User $salesman, CarbonInterface|string|null $date = null): array
    {
        $route = DB::table('routes')
            ->where('id', $routeId)
            ->where('branch_id', $branchId)
            ->first(['id', 'code', 'name']);

        return [
            'branch_id' => $branchId,
            'salesman_id' => $salesman->id,
            'route' => $route !== null ? ['id' => (int) $route->id, 'code' => (string) $route->code, 'name' => (string) $route->name] : null,
            'suggested_load' => $this->suggester->suggestForRoute($branchId, $routeId, $date),
            'active_promotions' => $this->promotions->activePromotionsFor($branchId, null),
            'read_only' => true,
        ];
    }

    public function requestTrip(array $header, array $requestedLines, User $actor): Trip
    {
        $branchId = $header['branch_id'];
        if (! $this->access->can($actor, 'van.loads.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to request van loads.');
        }

        $vehicle = trim($header['vehicle']);
        $salesmanId = $header['salesman_id'];

        // A van cannot start a new trip until its previous trip is signed
        $unsignedVehicleTrip = Trip::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('vehicle', $vehicle)
            ->where('status', '!=', Trip::STATUS_SIGNED)
            ->first();

        if ($unsignedVehicleTrip !== null) {
            throw new DomainException("Vehicle {$vehicle} cannot start a new trip until previous trip {$unsignedVehicleTrip->trip_no} is signed (current status: {$unsignedVehicleTrip->status}).");
        }

        $unsignedSalesmanTrip = Trip::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('salesman_id', $salesmanId)
            ->where('status', '!=', Trip::STATUS_SIGNED)
            ->first();

        if ($unsignedSalesmanTrip !== null) {
            throw new DomainException("Salesman cannot start a new trip until previous trip {$unsignedSalesmanTrip->trip_no} is signed.");
        }

        $tripDate = isset($header['trip_date'])
            ? ($header['trip_date'] instanceof CarbonInterface
                ? CarbonImmutable::instance($header['trip_date'])->setTimezone('Africa/Addis_Ababa')->toDateString()
                : CarbonImmutable::parse($header['trip_date'], 'Africa/Addis_Ababa')->toDateString())
            : CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();

        return DB::transaction(function () use ($header, $requestedLines, $actor, $branchId, $vehicle, $salesmanId, $tripDate): Trip {
            $tripNo = $this->numbers->next('van_load', $branchId);

            /** @var Trip $trip */
            $trip = Trip::withoutGlobalScopes()->create([
                'trip_no' => $tripNo,
                'branch_id' => $branchId,
                'trip_type' => $header['trip_type'] ?? Trip::TYPE_VAN,
                'vehicle' => $vehicle,
                'salesman_id' => $salesmanId,
                'route_id' => $header['route_id'] ?? null,
                'trip_date' => $tripDate,
                'status' => Trip::STATUS_REQUESTED,
                'created_by' => $actor->id,
                'notes' => $header['notes'] ?? null,
            ]);

            foreach ($requestedLines as $line) {
                $qty = max(0, (int) $line['qty_units']);
                if ($qty === 0) {
                    continue;
                }
                TripLoadLine::query()->create([
                    'trip_id' => $trip->id,
                    'product_id' => (int) $line['product_id'],
                    'opening_units' => $qty,
                ]);
            }

            return $trip->refresh()->load('loadLines');
        });
    }

    public function recordTopupTransfer(Trip $trip, array $lines, User $dispatcher, ?int $stockTransferId = null, ?string $notes = null): TripTransfer
    {
        if (! $this->access->can($dispatcher, 'van.loads.create', $trip->branch_id)) {
            throw new AuthorizationException('Only a Dispatcher or authorized manager may issue van top-ups.');
        }

        if ($lines === []) {
            throw new InvalidArgumentException('Top-up transfer must include at least one product line.');
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($trip, $lines, $dispatcher, $stockTransferId, $notes, $now): TripTransfer {
            foreach ($lines as $line) {
                $productId = (int) $line['product_id'];
                $qty = max(0, (int) $line['qty_units']);
                if ($qty === 0) {
                    continue;
                }

                $loadLine = TripLoadLine::query()->firstOrCreate(
                    ['trip_id' => $trip->id, 'product_id' => $productId],
                    ['opening_units' => 0, 'topup_units' => 0],
                );
                $loadLine->increment('topup_units', $qty);
            }

            /** @var TripTransfer $transfer */
            $transfer = TripTransfer::withoutGlobalScopes()->create([
                'branch_id' => $trip->branch_id,
                'trip_id' => $trip->id,
                'transfer_type' => TripTransfer::TYPE_VAN_TOPUP,
                'stock_transfer_id' => $stockTransferId,
                'lines' => $lines,
                'issued_by' => $dispatcher->id,
                'received_at' => $now,
                'notes' => $notes,
            ]);

            return $transfer;
        });
    }

    public function recordMiddayReturn(Trip $trip, array $lines, User $dispatcher, ?int $stockTransferId = null, ?string $notes = null): TripTransfer
    {
        if (! $this->access->can($dispatcher, 'van.loads.create', $trip->branch_id)) {
            throw new AuthorizationException('Only a Dispatcher or authorized manager may issue mid-day returns.');
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($trip, $lines, $dispatcher, $stockTransferId, $notes, $now): TripTransfer {
            foreach ($lines as $line) {
                $productId = (int) $line['product_id'];
                $qty = max(0, (int) $line['qty_units']);
                if ($qty === 0) {
                    continue;
                }

                $loadLine = TripLoadLine::query()->where('trip_id', $trip->id)->where('product_id', $productId)->firstOrFail();
                $loadLine->increment('midday_return_units', $qty);
            }

            /** @var TripTransfer $transfer */
            $transfer = TripTransfer::withoutGlobalScopes()->create([
                'branch_id' => $trip->branch_id,
                'trip_id' => $trip->id,
                'transfer_type' => TripTransfer::TYPE_MIDDAY_RETURN,
                'stock_transfer_id' => $stockTransferId,
                'lines' => $lines,
                'issued_by' => $dispatcher->id,
                'received_at' => $now,
                'notes' => $notes,
            ]);

            return $transfer;
        });
    }

    public function transferToBackupVan(Trip $brokenTrip, Trip $backupTrip, array $lines, User $dispatcher, ?string $notes = null): TripTransfer
    {
        if (! $this->access->can($dispatcher, 'van.loads.create', $brokenTrip->branch_id)) {
            throw new AuthorizationException('Only a Dispatcher or authorized manager may transfer stock to a backup van.');
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($brokenTrip, $backupTrip, $lines, $dispatcher, $notes, $now): TripTransfer {
            foreach ($lines as $line) {
                $productId = (int) $line['product_id'];
                $qty = max(0, (int) $line['qty_units']);
                if ($qty === 0) {
                    continue;
                }

                $src = TripLoadLine::query()->where('trip_id', $brokenTrip->id)->where('product_id', $productId)->firstOrFail();
                $src->increment('midday_return_units', $qty);

                $dst = TripLoadLine::query()->firstOrCreate(
                    ['trip_id' => $backupTrip->id, 'product_id' => $productId],
                    ['opening_units' => 0, 'topup_units' => 0],
                );
                $dst->increment('topup_units', $qty);
            }

            /** @var TripTransfer $transfer */
            $transfer = TripTransfer::withoutGlobalScopes()->create([
                'branch_id' => $brokenTrip->branch_id,
                'trip_id' => $brokenTrip->id,
                'transfer_type' => TripTransfer::TYPE_BACKUP_VAN,
                'target_trip_id' => $backupTrip->id,
                'lines' => $lines,
                'issued_by' => $dispatcher->id,
                'received_at' => $now,
                'notes' => $notes ?? "Breakdown transfer to {$backupTrip->trip_no}",
            ]);

            return $transfer;
        });
    }

    public function recordBreakage(Trip $trip, int $productId, int $qtyUnits, string $reason, string $photo, User $actor): TripBreakage
    {
        if ($qtyUnits <= 0) {
            throw new InvalidArgumentException('Breakage quantity must be positive.');
        }
        if (trim($reason) === '' || trim($photo) === '') {
            throw new InvalidArgumentException('Breakage requires both a reason and a photo.');
        }

        return DB::transaction(function () use ($trip, $productId, $qtyUnits, $reason, $photo, $actor): TripBreakage {
            $loadLine = TripLoadLine::query()->where('trip_id', $trip->id)->where('product_id', $productId)->first();
            if ($loadLine !== null) {
                $loadLine->increment('breakage_units', $qtyUnits);
            }

            /** @var TripBreakage $breakage */
            $breakage = TripBreakage::withoutGlobalScopes()->create([
                'branch_id' => $trip->branch_id,
                'trip_id' => $trip->id,
                'product_id' => $productId,
                'qty' => $qtyUnits,
                'reason' => trim($reason),
                'photo' => trim($photo),
                'recorded_by' => $actor->id,
            ]);

            return $breakage;
        });
    }

    public function recordExpense(Trip $trip, string $category, string $amount, string $receiptPhoto, User $actor, ?string $notes = null): TripExpense
    {
        if (trim($receiptPhoto) === '') {
            throw new InvalidArgumentException('Trip expenses require a receipt photo.');
        }

        $amt = Rounding::money($amount);
        if (! $amt->isPositive()) {
            throw new InvalidArgumentException('Expense amount must be positive.');
        }

        $capRaw = $this->settings->get('van_daily_expense_cap', $trip->branch_id);
        $cap = is_numeric($capRaw) ? Rounding::money((string) $capRaw) : null;

        $existingTotal = BigDecimal::of((string) (TripExpense::withoutGlobalScopes()->where('trip_id', $trip->id)->sum('amount') ?: '0'));
        $newTotal = $existingTotal->plus($amt);
        $withinCap = $cap === null || ! $cap->isPositive() || $newTotal->isLessThanOrEqualTo($cap);

        /** @var TripExpense $expense */
        $expense = TripExpense::withoutGlobalScopes()->create([
            'branch_id' => $trip->branch_id,
            'trip_id' => $trip->id,
            'category' => trim($category),
            'amount' => (string) $amt,
            'receipt_photo' => trim($receiptPhoto),
            'within_cap' => $withinCap,
            'notes' => $notes,
        ]);

        if (! $withinCap) {
            $this->notifyManagers(
                $trip->branch_id,
                "Van expense over cap on {$trip->trip_no}",
                "Cumulative trip expenses ({$newTotal} ETB) exceeded van_daily_expense_cap ({$cap} ETB).",
                ['trip_id' => $trip->id, 'expense_id' => $expense->id],
            );
        }

        return $expense;
    }

    public function checkCashHoldingLimit(Trip $trip, string $cashHeldEtb, User $actor): array
    {
        $held = Rounding::money($cashHeldEtb);
        $limitRaw = $this->settings->get('van_cash_limit', $trip->branch_id);
        $limit = is_numeric($limitRaw) ? Rounding::money((string) $limitRaw) : BigDecimal::of('0.00');
        $exceeded = $limit->isPositive() && $held->isGreaterThan($limit);

        if ($exceeded) {
            $this->notifyManagers(
                $trip->branch_id,
                "CASH LIMIT ALERT: Same-day banking required ({$trip->trip_no})",
                "Van {$trip->vehicle} is holding {$held} ETB (limit: {$limit} ETB). Same-day bank deposit required.",
                ['trip_id' => $trip->id, 'cash_held_etb' => (string) $held, 'limit_etb' => (string) $limit],
            );
        }

        return [
            'exceeded' => $exceeded,
            'limit_etb' => (string) $limit,
            'cash_held_etb' => (string) $held,
        ];
    }

    public function recordBankDeposit(Trip $trip, int $bankAccountId, string $transactionRef, string $amount, User $actor, ?string $notes = null): TripBankDeposit
    {
        if (trim($transactionRef) === '') {
            throw new InvalidArgumentException('Bank deposit requires a transaction reference.');
        }

        /** @var TripBankDeposit $deposit */
        $deposit = TripBankDeposit::withoutGlobalScopes()->create([
            'branch_id' => $trip->branch_id,
            'trip_id' => $trip->id,
            'bank_account_id' => $bankAccountId,
            'transaction_ref' => trim($transactionRef),
            'amount' => (string) Rounding::money($amount),
            'deposited_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            'recorded_by' => $actor->id,
            'notes' => $notes,
        ]);

        return $deposit;
    }

    public function recordIncident(
        Trip $trip,
        string $type,
        ?string $policeReportRef,
        ?array $supervisorCount,
        ?string $description,
        User $actor,
    ): TripIncident {
        if (in_array($type, [TripIncident::TYPE_ACCIDENT, TripIncident::TYPE_THEFT], true)) {
            if ($policeReportRef === null || trim($policeReportRef) === '') {
                throw new InvalidArgumentException("Incident type [{$type}] requires a police_report_ref.");
            }
            if ($supervisorCount === null || $supervisorCount === []) {
                throw new InvalidArgumentException("Incident type [{$type}] requires a supervisor_count.");
            }
        }

        /** @var TripIncident $incident */
        $incident = TripIncident::withoutGlobalScopes()->create([
            'branch_id' => $trip->branch_id,
            'trip_id' => $trip->id,
            'type' => $type,
            'police_report_ref' => $policeReportRef !== null ? trim($policeReportRef) : null,
            'supervisor_count' => $supervisorCount,
            'insurance_claim_status' => in_array($type, [TripIncident::TYPE_ACCIDENT, TripIncident::TYPE_THEFT], true)
                ? TripIncident::CLAIM_FILED
                : TripIncident::CLAIM_NONE,
            'description' => $description,
            'reported_by' => $actor->id,
        ]);

        $this->notifyManagers(
            $trip->branch_id,
            "VAN INCIDENT ({$type}) on {$trip->trip_no}",
            'Vehicle '.$trip->vehicle.' reported '.$type.($policeReportRef ? " (Police Ref: {$policeReportRef})" : '').'.',
            ['trip_id' => $trip->id, 'incident_id' => $incident->id, 'type' => $type],
        );

        return $incident;
    }

    public function recordFieldNote(
        Trip $trip,
        string $noteType,
        string $notes,
        User $actor,
        ?int $customerId = null,
        ?int $productId = null,
        ?int $qtyLostCases = null,
    ): TripFieldNote {
        if (trim($notes) === '') {
            throw new InvalidArgumentException('Field note text is required.');
        }

        /** @var TripFieldNote $note */
        $note = TripFieldNote::withoutGlobalScopes()->create([
            'branch_id' => $trip->branch_id,
            'trip_id' => $trip->id,
            'note_type' => $noteType,
            'customer_id' => $customerId,
            'product_id' => $productId,
            'qty_lost_cases' => $qtyLostCases,
            'notes' => trim($notes),
            'recorded_by' => $actor->id,
            'recorded_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ]);

        if ($noteType === TripFieldNote::TYPE_PRICE_DISPUTE) {
            $this->notifyManagers(
                $trip->branch_id,
                "Field price dispute on {$trip->trip_no}",
                trim($notes),
                ['trip_id' => $trip->id, 'note_id' => $note->id],
            );
        }

        return $note;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function notifyManagers(int $branchId, string $title, string $body, array $meta = []): void
    {
        $roleIds = DB::table('roles')
            ->whereIn('name', ['Sales Manager', 'Operations Manager', 'Owner/General Manager'])
            ->pluck('id')
            ->all();

        $userIds = DB::table('role_assignments')
            ->whereIn('role_id', $roleIds)
            ->where(static function ($q) use ($branchId): void {
                $q->where('branch_id', $branchId)->orWhereNull('branch_id');
            })
            ->pluck('user_id')
            ->unique()
            ->all();

        $recipients = User::query()->whereIn('id', $userIds)->get();
        if ($recipients->isNotEmpty()) {
            $this->notifications->notify($recipients, $title, $body, $meta);
        }
    }
}
