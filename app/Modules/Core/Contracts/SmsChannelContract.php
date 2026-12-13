<?php

namespace App\Modules\Core\Contracts;

/**
 * Optional SMS delivery channel contract (could-have).
 */
interface SmsChannelContract
{
    public function send(string $phone, string $message): void;
}
