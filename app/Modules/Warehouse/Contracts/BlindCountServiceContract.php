<?php

namespace App\Modules\Warehouse\Contracts;

use App\Models\User;
use App\Modules\Warehouse\Models\CountLine;
use App\Modules\Warehouse\Models\CountSession;
use App\Modules\Warehouse\Models\Investigation;

interface BlindCountServiceContract
{
    /**
     * Blind count payload for counters: NEVER includes system_units or variance_units.
     *
     * @return array<string, mixed>
     */
    public function blindSheetPayload(CountSession $session, User $viewer): array;

    /**
     * Submit physical Count 1 quantities (cases + loose).
     * Enforces witness != counter and SoD Rules 5 & 6.
     *
     * @param  list<array{
     *     line_id: int,
     *     count1_cases: int,
     *     count1_loose?: int,
     *     client_uuid?: string|null,
     *     notes?: string|null,
     * }>  $lines
     */
    public function submitCount1(CountSession $session, array $lines, User $counter): CountSession;

    /**
     * Office user enters or loads system quantities AFTER Count 1 is submitted (state: system_entered).
     * Enforces SoD Rule 6 (counter cannot view/enter system quantity).
     * Variances above tolerance_count require a second-person recount and open a 24h Investigation.
     *
     * @param  array<int, int>|null  $manualSystemUnitsByLineId
     * @return array{
     *     session_id: int,
     *     status: string,
     *     recount_required_line_ids: list<int>,
     *     investigations_created: list<int>,
     * }
     */
    public function enterSystemQuantities(
        CountSession $session,
        User $officeUser,
        ?array $manualSystemUnitsByLineId = null,
    ): array;

    /**
     * Submit second-person recount for variance lines.
     * Enforces recounter != counter and validates Module 03 reason codes (A-G).
     *
     * @param  list<array{
     *     line_id: int,
     *     recount_cases: int,
     *     recount_loose?: int,
     *     reason_code?: string|null,
     *     notes?: string|null,
     * }>  $lines
     */
    public function submitRecount(CountSession $session, array $lines, User $recounter): CountSession;

    /**
     * Assign a Module 03 stock_count reason code (A-G) to a count line.
     */
    public function assignReasonCode(CountLine $line, string $reasonCode, ?string $notes, User $user): CountLine;

    /**
     * Record findings and resolve an open variance investigation.
     */
    public function resolveInvestigation(Investigation $investigation, string $findings, User $user): Investigation;
}
