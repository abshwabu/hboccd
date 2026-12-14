<?php

namespace App\Modules\Warehouse\Notifications;

use Illuminate\Notifications\Notification;

class WarehouseAlertNotification extends Notification
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        private readonly string $title,
        private readonly string $body,
        private readonly string $alertType,
        private readonly array $data = [],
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
        return array_merge([
            'title' => $this->title,
            'body' => $this->body,
            'alert_type' => $this->alertType,
        ], $this->data);
    }
}
