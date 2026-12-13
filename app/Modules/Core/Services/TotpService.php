<?php

namespace App\Modules\Core\Services;

use InvalidArgumentException;

/**
 * Pure-PHP RFC 6238 TOTP generator and verifier for optional two-factor authentication.
 */
final class TotpService
{
    private const string BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public const int PERIOD = 30;

    public const int DIGITS = 6;

    public function generateSecret(int $length = 32): string
    {
        $secret = '';
        $maxIndex = strlen(self::BASE32_ALPHABET) - 1;

        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[random_int(0, $maxIndex)];
        }

        return $secret;
    }

    public function provisioningUri(string $label, string $secret, string $issuer = 'Haji Buno OCCD ERP'): string
    {
        $encodedIssuer = rawurlencode($issuer);
        $encodedLabel = rawurlencode("{$issuer}:{$label}");

        return "otpauth://totp/{$encodedLabel}?secret={$secret}&issuer={$encodedIssuer}&digits=".self::DIGITS.'&period='.self::PERIOD;
    }

    public function generateCode(string $secret, ?int $timestamp = null): string
    {
        $timeSlice = intdiv($timestamp ?? time(), self::PERIOD);
        $key = $this->base32Decode($secret);
        $timeBytes = pack('N*', 0).pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $timeBytes, $key, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $otp = $binary % (10 ** self::DIGITS);

        return str_pad((string) $otp, self::DIGITS, '0', STR_PAD_LEFT);
    }

    public function verify(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $normalizedCode = trim($code);
        if (! preg_match('/^\d{6}$/', $normalizedCode)) {
            return false;
        }

        $now = $timestamp ?? time();

        for ($offset = -$window; $offset <= $window; $offset++) {
            $candidate = $this->generateCode($secret, $now + ($offset * self::PERIOD));
            if (hash_equals($candidate, $normalizedCode)) {
                return true;
            }
        }

        return false;
    }

    private function base32Decode(string $secret): string
    {
        $clean = strtoupper(str_replace([' ', '-', '='], '', $secret));

        if ($clean === '') {
            throw new InvalidArgumentException('TOTP secret must not be empty.');
        }

        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        foreach (str_split($clean) as $char) {
            $value = strpos(self::BASE32_ALPHABET, $char);
            if ($value === false) {
                throw new InvalidArgumentException("Invalid Base32 character [{$char}] in TOTP secret.");
            }

            $buffer = ($buffer << 5) | $value;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
