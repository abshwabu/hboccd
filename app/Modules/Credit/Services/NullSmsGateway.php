<?php

namespace App\Modules\Credit\Services;

use App\Modules\Credit\Contracts\SmsGatewayContract;

/**
 * Documented default SMS gateway implementation (no external provider configured yet).
 */
class NullSmsGateway implements SmsGatewayContract
{
    public function send(string $phone, string $message): array
    {
        return [
            'sent' => false,
            'provider' => 'null',
            'reference' => null,
        ];
    }
}
