<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class Rounding
{
    public const int MONEY_SCALE = 2;

    public const int UNIT_PRICE_SCALE = 4;

    /**
     * Round a monetary value to 2 decimal places using half-up rounding.
     */
    public static function money(BigDecimal|int|string $amount): BigDecimal
    {
        return BigDecimal::of($amount)->toScale(self::MONEY_SCALE, RoundingMode::HalfUp);
    }

    /**
     * Round a bottler unit price to 4 decimal places using half-up rounding.
     */
    public static function unitPrice(BigDecimal|int|string $price): BigDecimal
    {
        return BigDecimal::of($price)->toScale(self::UNIT_PRICE_SCALE, RoundingMode::HalfUp);
    }

    /**
     * Return a monetary value as an exact 2-decimal string.
     */
    public static function moneyString(BigDecimal|int|string $amount): string
    {
        return (string) self::money($amount);
    }

    /**
     * Return a bottler unit price as an exact 4-decimal string.
     */
    public static function unitPriceString(BigDecimal|int|string $price): string
    {
        return (string) self::unitPrice($price);
    }

    /**
     * Format a monetary amount in accounting format with comma thousands separators (e.g. 1,250,000.00).
     */
    public static function formatMoney(BigDecimal|int|float|string|null $amount, int $decimals = self::MONEY_SCALE): string
    {
        if ($amount === null || $amount === '') {
            return number_format(0, $decimals, '.', ',');
        }

        if ($amount instanceof BigDecimal) {
            $raw = (string) $amount->toScale($decimals, RoundingMode::HalfUp);
        } elseif (is_string($amount)) {
            $clean = str_replace(',', '', trim($amount));
            $raw = is_numeric($clean)
                ? (string) BigDecimal::of($clean)->toScale($decimals, RoundingMode::HalfUp)
                : number_format(0, $decimals, '.', '');
        } else {
            return number_format((float) $amount, $decimals, '.', ',');
        }

        $negative = str_starts_with($raw, '-');
        if ($negative) {
            $raw = substr($raw, 1);
        }

        $parts = explode('.', $raw, 2);
        $intPart = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[0]) ?? $parts[0];
        $formatted = $decimals > 0 && isset($parts[1]) ? "{$intPart}.{$parts[1]}" : $intPart;

        return $negative ? "-{$formatted}" : $formatted;
    }

    /**
     * Format an integer quantity with comma thousands separators (e.g. 1,000,000).
     */
    public static function formatInt(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $clean = is_string($value) ? str_replace(',', '', trim($value)) : $value;

        return is_numeric($clean) ? number_format((int) round((float) $clean), 0, '.', ',') : (string) $value;
    }
}
