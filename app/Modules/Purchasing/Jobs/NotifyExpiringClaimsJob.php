<?php

namespace App\Modules\Purchasing\Jobs;

use App\Models\User;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Purchasing\Models\Claim;
use App\Modules\Purchasing\Notifications\ClaimDeadlineApproachingNotification;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled job that notifies Finance and Purchasing managers N days before a supplier claim deadline.
 */
class NotifyExpiringClaimsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $daysBeforeDeadline = 3,
        public readonly ?string $asOfDate = null,
    ) {}

    public function handle(NotificationServiceContract $notifications): void
    {
        $today = $this->asOfDate !== null
            ? CarbonImmutable::parse($this->asOfDate, 'Africa/Addis_Ababa')->startOfDay()
            : CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();
        $cutoff = $today->addDays(max(0, $this->daysBeforeDeadline))->toDateString();

        $expiring = Claim::withoutGlobalScopes()
            ->whereIn('status', [Claim::STATUS_OPEN, Claim::STATUS_SUBMITTED])
            ->whereDate('deadline', '>=', $today->toDateString())
            ->whereDate('deadline', '<=', $cutoff)
            ->get();

        foreach ($expiring as $claim) {
            $recipientIds = DB::table('role_assignments')
                ->join('roles', 'roles.id', '=', 'role_assignments.role_id')
                ->whereIn('roles.name', ['Owner/General Manager', 'Finance/Accountant', 'Operations Manager'])
                ->where(static function ($q) use ($claim): void {
                    $q->whereNull('role_assignments.branch_id')
                        ->orWhere('role_assignments.branch_id', $claim->branch_id);
                })
                ->pluck('role_assignments.user_id')
                ->unique()
                ->all();

            if ($recipientIds === []) {
                continue;
            }

            $recipients = User::query()->whereIn('id', $recipientIds)->where('is_active', true)->get();
            $notifications->send($recipients, new ClaimDeadlineApproachingNotification($claim));
        }
    }
}
