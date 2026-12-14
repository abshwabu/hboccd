<?php

namespace App\Modules\Sales\Jobs;

use App\Models\User;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class NotifyUncollectedOrdersJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(DepotSalesServiceContract $sales, NotificationServiceContract $notifications): void
    {
        $branchIds = DB::table('branches')->where('is_active', true)->pluck('id')->all();
        $managerRoleIds = DB::table('roles')
            ->whereIn('name', ['Sales Manager', 'Operations Manager', 'Warehouse Manager/Supervisor'])
            ->pluck('id')
            ->all();

        foreach ($branchIds as $branchId) {
            $overdue = $sales->uncollectedPaidOrders((int) $branchId, onlyOverdue: true);
            if ($overdue === []) {
                continue;
            }

            $userIds = DB::table('role_assignments')
                ->whereIn('role_id', $managerRoleIds)
                ->where(static function ($q) use ($branchId): void {
                    $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                })
                ->pluck('user_id')
                ->unique()
                ->all();

            $recipients = User::query()->whereIn('id', $userIds)->get();
            if ($recipients->isEmpty()) {
                continue;
            }

            $orderNos = implode(', ', array_map(static fn ($o): string => $o->order_no, $overdue));
            $notifications->notify(
                recipients: $recipients,
                title: 'Paid-but-uncollected orders past time limit',
                body: count($overdue)." paid order(s) remain uncollected past the configured limit: {$orderNos}",
                meta: ['branch_id' => (int) $branchId, 'count' => count($overdue)],
            );
        }
    }
}
