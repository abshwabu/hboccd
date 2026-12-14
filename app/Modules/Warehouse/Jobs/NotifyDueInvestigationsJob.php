<?php

namespace App\Modules\Warehouse\Jobs;

use App\Models\User;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Warehouse\Models\Investigation;
use App\Modules\Warehouse\Notifications\InvestigationReminderNotification;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class NotifyDueInvestigationsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly int $remindHoursBeforeDue = 4,
        private readonly ?string $asOf = null,
    ) {}

    public function handle(NotificationServiceContract $notifications): void
    {
        $now = $this->asOf !== null
            ? CarbonImmutable::parse($this->asOf, 'Africa/Addis_Ababa')
            : CarbonImmutable::now('Africa/Addis_Ababa');

        $cutoff = $now->addHours($this->remindHoursBeforeDue);

        $investigations = Investigation::withoutGlobalScopes()
            ->whereIn('status', [Investigation::STATUS_OPEN, Investigation::STATUS_IN_PROGRESS])
            ->where('due_at', '<=', $cutoff)
            ->get();

        foreach ($investigations as $inv) {
            if ($inv->owner_id === null) {
                continue;
            }

            /** @var User|null $owner */
            $owner = User::query()->find($inv->owner_id);
            if ($owner === null) {
                continue;
            }

            $isOverdue = $inv->due_at->lessThanOrEqualTo($now);

            $notifications->send(
                $owner,
                new InvestigationReminderNotification(
                    $inv->id,
                    $inv->due_at->toDateTimeString(),
                    $isOverdue,
                ),
            );

            $inv->forceFill(['last_reminded_at' => $now])->save();
        }
    }
}
