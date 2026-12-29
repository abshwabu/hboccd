<?php

namespace App\Modules\Hr\Jobs;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\WorkflowNotificationService;
use App\Modules\Hr\Models\PayrollReminderSetting;
use App\Modules\Hr\Models\PayrollRun;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Checks each active branch's configured monthly payroll reminder day & time
 * and notifies Finance, Operations Manager, and Owner/General Manager once per month
 * until that month's payroll run is posted.
 */
class SendMonthlyPayrollRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly ?string $asOfIso = null,
        public readonly bool $forceSend = false,
        public readonly ?int $onlyBranchId = null,
    ) {}

    public function handle(WorkflowNotificationService $notifier): int
    {
        $now = $this->asOfIso !== null
            ? CarbonImmutable::parse($this->asOfIso, 'Africa/Addis_Ababa')
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $currentPeriod = $now->format('Y-m');
        $sentCount = 0;

        $branches = Branch::query()
            ->where('is_active', true)
            ->when($this->onlyBranchId !== null, fn ($q) => $q->where('id', $this->onlyBranchId))
            ->get(['id', 'code', 'name']);

        foreach ($branches as $branch) {
            $setting = PayrollReminderSetting::forBranch((int) $branch->id);

            if (! $this->forceSend) {
                if (! $setting->is_enabled) {
                    continue;
                }

                if ($setting->last_reminded_period === $currentPeriod) {
                    continue;
                }

                $targetDay = max(1, min(28, (int) $setting->day_of_month));
                $timeParts = explode(':', $setting->reminder_time);
                $targetHour = max(0, min(23, (int) ($timeParts[0] ?? 9)));
                $targetMin = max(0, min(59, (int) ($timeParts[1] ?? 0)));

                $scheduledAt = $now->setDay($targetDay)->setTime($targetHour, $targetMin, 0);
                if ($now->lessThan($scheduledAt)) {
                    continue;
                }

                $alreadyPosted = PayrollRun::withoutGlobalScopes()
                    ->where('branch_id', $branch->id)
                    ->where('period', $currentPeriod)
                    ->where('status', PayrollRun::STATUS_POSTED)
                    ->exists();

                if ($alreadyPosted) {
                    $setting->forceFill(['last_reminded_period' => $currentPeriod])->save();

                    continue;
                }
            }

            $notified = $notifier->notifyRoles(
                branchId: (int) $branch->id,
                roleNames: WorkflowNotificationService::FINANCE_AND_ADMIN_ROLES,
                title: "Monthly Payroll Reminder — {$branch->name} ({$currentPeriod})",
                body: "It is time to calculate, approve, and post {$currentPeriod} payroll for {$branch->name} ({$branch->code}) so salaries and Finance GL entries are recorded on schedule.",
                actionLabel: 'Open Payroll',
                actionUrl: '/admin/payroll',
                color: 'warning',
            );

            if ($notified > 0) {
                $sentCount += $notified;
            }

            if (! $this->forceSend) {
                $setting->forceFill(['last_reminded_period' => $currentPeriod])->save();
            }
        }

        return $sentCount;
    }
}
