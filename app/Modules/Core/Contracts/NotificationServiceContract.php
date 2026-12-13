<?php

namespace App\Modules\Core\Contracts;

use App\Models\User;
use Illuminate\Notifications\Notification;

interface NotificationServiceContract
{
    /**
     * @param  User|iterable<User>  $recipients
     */
    public function send(User|iterable $recipients, Notification $notification): void;

    /**
     * @param  User|iterable<User>  $recipients
     * @param  array<string, mixed>  $meta
     */
    public function notify(User|iterable $recipients, string $title, string $body, array $meta = []): void;
}
