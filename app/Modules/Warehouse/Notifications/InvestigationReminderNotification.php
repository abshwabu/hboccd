<?php

namespace App\Modules\Warehouse\Notifications;

use Illuminate\Notifications\Notification;

class InvestigationReminderNotification extends Notification
{
    public function __construct(
        private readonly int $investigationId,
        private readonly string $dueAt,
        private readonly bool $isOverdue,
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
        $prefix = $this->isOverdue ? 'OVERDUE Investigation' : 'Investigation Due Soon';

        return [
            'title' => "{$prefix} #{$this->investigationId}",
            'body' => "Variance investigation #{$this->investigationId} is due at {$this->dueAt}. Record findings and resolve.",
            'investigation_id' => $this->investigationId,
            'due_at' => $this->dueAt,
            'is_overdue' => $this->isOverdue,
        ];
    }
}
