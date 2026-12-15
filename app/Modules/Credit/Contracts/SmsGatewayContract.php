<?php

namespace App\Modules\Credit\Contracts;

/**
 * SMS gateway contract for optional customer payment reminders.
 * Default binding is NullSmsGateway until an Ethiopian SMS provider is configured.
 */
interface SmsGatewayContract
{
    /**
     * Send an SMS reminder to a customer phone number.
     *
     * @return array{sent: bool, provider: string, reference: ?string}
     */
    public function send(string $phone, string $message): array;
}
