<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Contracts\SmsChannelContract;
use Illuminate\Support\Facades\Log;

/**
 * Default documented SMS channel implementation (logs outbound SMS until an SMS gateway is configured).
 */
final class LogSmsChannel implements SmsChannelContract
{
    public function send(string $phone, string $message): void
    {
        Log::info('SMS channel stub invoked', [
            'phone' => $phone,
            'message' => $message,
        ]);
    }
}
