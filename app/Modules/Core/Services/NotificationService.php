<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Core\Notifications\SystemNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as NotificationFacade;

class NotificationService implements NotificationServiceContract
{
    /**
     * @param  User|iterable<User>  $recipients
     */
    public function send(User|iterable $recipients, Notification $notification): void
    {
        NotificationFacade::send($recipients, $notification);
    }

    /**
     * @param  User|iterable<User>  $recipients
     * @param  array<string, mixed>  $meta
     */
    public function notify(User|iterable $recipients, string $title, string $body, array $meta = []): void
    {
        $this->send($recipients, new SystemNotification($title, $body, $meta));
    }
}
