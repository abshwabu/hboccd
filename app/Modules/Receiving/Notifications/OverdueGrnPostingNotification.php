<?php

namespace App\Modules\Receiving\Notifications;

use Illuminate\Notifications\Notification;

class OverdueGrnPostingNotification extends Notification
{
    public function __construct(
        private readonly string $grnNo,
        private readonly int $hoursElapsed,
        private readonly int $deadlineHours,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => "Overdue GRN posting: {$this->grnNo}",
            'body' => "GRN {$this->grnNo} has been open for {$this->hoursElapsed} hours (deadline: {$this->deadlineHours} hours). Please sign off and post immediately.",
            'grn_no' => $this->grnNo,
            'hours_elapsed' => $this->hoursElapsed,
            'deadline_hours' => $this->deadlineHours,
        ];
    }
}
