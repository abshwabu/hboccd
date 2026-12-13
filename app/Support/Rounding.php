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
}
