<?php

namespace App\Modules\Reporting\Services;

use App\Models\User;
use App\Modules\Reporting\Contracts\ReportRegistryContract;
use App\Modules\Reporting\Contracts\ReportRunnerContract;
use App\Modules\Reporting\Contracts\ReportSubscriptionServiceContract;
use App\Modules\Reporting\DTOs\ReportFilters;
use App\Modules\Reporting\Mail\ScheduledReportMail;
use App\Modules\Reporting\Models\ReportSubscription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

class ReportSubscriptionService implements ReportSubscriptionServiceContract
{
    public function __construct(
        private readonly ReportRegistryContract $registry,
        private readonly ReportRunnerContract $runner,
    ) {}

    public function subscribe(
        User $user,
        string $reportKey,
        string $frequency,
        string $format = ReportSubscription::FORMAT_PDF,
        ?int $branchId = null,
        array $recipients = [],
        ?array $filters = null,
        ?CarbonInterface $nextRunAt = null,
    ): ReportSubscription {
        // Ensure the report exists
        $this->registry->get($reportKey);

        if (! in_array($frequency, [ReportSubscription::FREQ_DAILY, ReportSubscription::FREQ_WEEKLY, ReportSubscription::FREQ_MONTHLY], true)) {
            throw new InvalidArgumentException("Invalid report subscription frequency [{$frequency}].");
        }

        if (! in_array($format, [ReportSubscription::FORMAT_PDF, ReportSubscription::FORMAT_XLSX], true)) {
            throw new InvalidArgumentException("Invalid report subscription format [{$format}].");
        }

        $emails = $recipients !== [] ? $recipients : [$user->email];
        $next = $nextRunAt !== null
            ? CarbonImmutable::instance($nextRunAt)
            : $this->computeNextRun(CarbonImmutable::now(), $frequency);

        /** @var ReportSubscription $sub */
        $sub = ReportSubscription::query()->create([
            'branch_id' => $branchId,
            'user_id' => $user->id,
            'report_key' => $reportKey,
            'frequency' => $frequency,
            'format' => $format,
            'recipients' => $emails,
            'filters_json' => $filters,
            'is_active' => true,
            'next_run_at' => $next,
        ]);

        return $sub;
    }

    public function seedDefaults(User $salesUser, User $ownerUser, ?int $branchId = null): array
    {
        $nearExpiry = $this->subscribe(
            user: $salesUser,
            reportKey: 'ops.near_expiry',
            frequency: ReportSubscription::FREQ_WEEKLY,
            format: ReportSubscription::FORMAT_XLSX,
            branchId: $branchId,
            recipients: [$salesUser->email],
        );

        $monthlyKpi = $this->subscribe(
            user: $ownerUser,
            reportKey: 'ops.count_accuracy',
            frequency: ReportSubscription::FREQ_MONTHLY,
            format: ReportSubscription::FORMAT_PDF,
            branchId: null,
            recipients: [$ownerUser->email],
        );

        return [$nearExpiry, $monthlyKpi];
    }

    public function runDue(?CarbonInterface $now = null, string $disk = 'local'): int
    {
        $asOf = $now !== null ? CarbonImmutable::instance($now) : CarbonImmutable::now();

        $due = ReportSubscription::query()
            ->where('is_active', true)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', $asOf)
            ->get();

        $delivered = 0;

        foreach ($due as $sub) {
            /** @var User|null $user */
            $user = User::query()->find($sub->user_id);
            if ($user === null) {
                continue;
            }

            $dateFrom = match ($sub->frequency) {
                ReportSubscription::FREQ_DAILY => $asOf->subDay()->toDateString(),
                ReportSubscription::FREQ_WEEKLY => $asOf->subWeek()->toDateString(),
                default => $asOf->subMonth()->startOfMonth()->toDateString(),
            };

            $filters = new ReportFilters(
                dateFrom: $dateFrom,
                dateTo: $asOf->toDateString(),
                branchId: $sub->branch_id,
                consolidated: $sub->branch_id === null,
                extra: is_array($sub->filters_json) ? $sub->filters_json : [],
            );

            $result = $this->runner->run($sub->report_key, $filters, $user);

            $path = $sub->format === ReportSubscription::FORMAT_PDF
                ? $this->runner->exportPdf($result, $disk)
                : $this->runner->exportExcel($result, $disk);

            Mail::to($sub->recipients)->send(new ScheduledReportMail(
                reportTitle: $result->title,
                frequency: $sub->frequency,
                format: $sub->format,
                storagePath: $path,
                disk: $disk,
            ));

            $sub->update([
                'last_sent_at' => $asOf,
                'next_run_at' => $this->computeNextRun($asOf, $sub->frequency),
            ]);

            $delivered++;
        }

        return $delivered;
    }

    private function computeNextRun(CarbonImmutable $from, string $frequency): CarbonImmutable
    {
        return match ($frequency) {
            ReportSubscription::FREQ_DAILY => $from->addDay(),
            ReportSubscription::FREQ_WEEKLY => $from->addWeek(),
            default => $from->addMonth(),
        };
    }
}
