<?php

namespace App\Modules\Receiving\Jobs;

use App\Models\User;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Notifications\OverdueGrnPostingNotification;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class NotifyOverdueGrnsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly ?string $asOf = null,
    ) {}

    public function handle(NotificationServiceContract $notifications, SettingsContract $settings): void
    {
        $now = $this->asOf !== null
            ? CarbonImmutable::parse($this->asOf, 'Africa/Addis_Ababa')
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $openGrns = GoodsReceipt::withoutGlobalScopes()
            ->where('status', '!=', GoodsReceipt::STATUS_POSTED)
            ->get();

        $supervisorRoleIds = DB::table('roles')
            ->whereIn('name', ['Warehouse Manager/Supervisor', 'Operations Manager', 'Owner/General Manager'])
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($supervisorRoleIds === []) {
            return;
        }

        foreach ($openGrns as $grn) {
            $deadlineRaw = $settings->get('grn_post_deadline_hours', $grn->branch_id);
            $deadlineHours = is_numeric($deadlineRaw) ? max(1, (int) $deadlineRaw) : 4;

            $hoursElapsed = (int) floor($grn->received_at->diffInHours($now, false));
            if ($hoursElapsed < $deadlineHours) {
                continue;
            }

            $recipientIds = DB::table('role_assignments')
                ->whereIn('role_id', $supervisorRoleIds)
                ->where(static function ($q) use ($grn): void {
                    $q->whereNull('branch_id')->orWhere('branch_id', $grn->branch_id);
                })
                ->pluck('user_id')
                ->unique()
                ->values()
                ->all();

            if ($recipientIds === []) {
                continue;
            }

            $recipients = User::query()->whereIn('id', $recipientIds)->get();
            if ($recipients->isEmpty()) {
                continue;
            }

            $notifications->send(
                $recipients,
                new OverdueGrnPostingNotification($grn->grn_no, $hoursElapsed, $deadlineHours),
            );
        }
    }
}
