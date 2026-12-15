<?php

namespace App\Modules\Van\Contracts;

use App\Models\User;
use App\Modules\Van\Models\Trip;
use App\Modules\Van\Models\TripBankDeposit;
use App\Modules\Van\Models\TripBreakage;
use App\Modules\Van\Models\TripExpense;
use App\Modules\Van\Models\TripFieldNote;
use App\Modules\Van\Models\TripIncident;
use App\Modules\Van\Models\TripTransfer;
use Carbon\CarbonInterface;

interface VanTripServiceContract
{
    /**
     * 1. Morning check-in: read-only briefing (route, load suggestions/targets, active promotions).
     *
     * @return array<string, mixed>
     */
    public function morningCheckIn(int $branchId, int $routeId, User $salesman, CarbonInterface|string|null $date = null): array;

    /**
     * 2. Request a new van or delivery trip.
     * Blocks if the vehicle or salesman still has any unsigned previous trip.
     *
     * @param  array{
     *     branch_id: int,
     *     trip_type?: string,
     *     vehicle: string,
     *     salesman_id: int,
     *     route_id?: int|null,
     *     trip_date?: CarbonInterface|string|null,
     *     notes?: string|null,
     * }  $header
     * @param  list<array{product_id: int, qty_units: int}>  $requestedLines
     */
    public function requestTrip(array $header, array $requestedLines, User $actor): Trip;

    /**
     * 3a. Dispatcher-issued stock transfer for van top-up (type: van_topup) received on the van.
     *
     * @param  list<array{product_id: int, qty_units: int}>  $lines
     */
    public function recordTopupTransfer(Trip $trip, array $lines, User $dispatcher, ?int $stockTransferId = null, ?string $notes = null): TripTransfer;

    /**
     * 3b. Dispatcher-issued mid-day return transfer from van back to depot.
     *
     * @param  list<array{product_id: int, qty_units: int}>  $lines
     */
    public function recordMiddayReturn(Trip $trip, array $lines, User $dispatcher, ?int $stockTransferId = null, ?string $notes = null): TripTransfer;

    /**
     * 3c. Transfer stock to a backup van after a breakdown via transfer document.
     *
     * @param  list<array{product_id: int, qty_units: int}>  $lines
     */
    public function transferToBackupVan(Trip $brokenTrip, Trip $backupTrip, array $lines, User $dispatcher, ?string $notes = null): TripTransfer;

    /**
     * 4a. Record in-transit breakage immediately with mandatory reason and photo.
     */
    public function recordBreakage(Trip $trip, int $productId, int $qtyUnits, string $reason, string $photo, User $actor): TripBreakage;

    /**
     * 4b. Record route expense with mandatory receipt photo; checks van_daily_expense_cap and alerts if over cap.
     */
    public function recordExpense(Trip $trip, string $category, string $amount, string $receiptPhoto, User $actor, ?string $notes = null): TripExpense;

    /**
     * 4c. Check cash held against van_cash_limit; raises alert requiring same-day banking if exceeded.
     *
     * @return array{exceeded: bool, limit_etb: string, cash_held_etb: string}
     */
    public function checkCashHoldingLimit(Trip $trip, string $cashHeldEtb, User $actor): array;

    /**
     * Record a same-day bank deposit with transaction reference.
     */
    public function recordBankDeposit(Trip $trip, int $bankAccountId, string $transactionRef, string $amount, User $actor, ?string $notes = null): TripBankDeposit;

    /**
     * 4d. Record incident (breakdown | accident | theft). Accident/theft require police_report_ref & supervisor_count.
     *
     * @param  array<string, mixed>|null  $supervisorCount
     */
    public function recordIncident(
        Trip $trip,
        string $type,
        ?string $policeReportRef,
        ?array $supervisorCount,
        ?string $description,
        User $actor,
    ): TripIncident;

    /**
     * 5. Record price dispute, lost sale (out of stock), or optional outlet visit note (never edits prices or settlement math).
     */
    public function recordFieldNote(
        Trip $trip,
        string $noteType,
        string $notes,
        User $actor,
        ?int $customerId = null,
        ?int $productId = null,
        ?int $qtyLostCases = null,
    ): TripFieldNote;
}
