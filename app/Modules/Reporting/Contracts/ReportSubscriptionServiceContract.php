<?php

namespace App\Modules\Reporting\Contracts;

use App\Models\User;
use App\Modules\Reporting\Models\ReportSubscription;
use Carbon\CarbonInterface;

interface ReportSubscriptionServiceContract
{
    /**
     * @param  list<string>  $recipients
     * @param  array<string, mixed>|null  $filters
     */
    public function subscribe(
        User $user,
        string $reportKey,
        string $frequency,
        string $format = ReportSubscription::FORMAT_PDF,
        ?int $branchId = null,
        array $recipients = [],
        ?array $filters = null,
        ?CarbonInterface $nextRunAt = null,
    ): ReportSubscription;

    /**
     * Pre-configure default scheduled reports:
     * - Weekly near-expiry list to Sales
     * - Monthly KPI pack to Owner
     *
     * @return list<ReportSubscription>
     */
    public function seedDefaults(User $salesUser, User $ownerUser, ?int $branchId = null): array;

    /**
     * Execute and email all due active report subscriptions.
     */
    public function runDue(?CarbonInterface $now = null, string $disk = 'local'): int;
}
