<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money as BrickMoney;

final class Money
{
    public const string CURRENCY = 'ETB';

    /**
     * Create an ETB Money value rounded half-up to 2 decimal places.
     */
    public static function etb(BigDecimal|int|string $amount): BrickMoney
    {
        return BrickMoney::of(Rounding::money($amount), self::CURRENCY, roundingMode: RoundingMode::HalfUp);
    }

    /**
     * Create a zero ETB Money value.
     */
    public static function zero(): BrickMoney
    {
        return BrickMoney::zero(self::CURRENCY);
    }

    /**
     * Create an ETB Money value from minor units (santim).
     */
    public static function fromMinor(int|string $minorUnits): BrickMoney
    {
        return BrickMoney::ofMinor($minorUnits, self::CURRENCY);
    }

    /**
     * Sum zero or more ETB Money amounts.
     */
    public static function sum(BrickMoney ...$amounts): BrickMoney
    {
        $total = self::zero();

        foreach ($amounts as $amount) {
            $total = $total->plus($amount);
        }

        return $total;
    }

    /**
     * Multiply an ETB Money amount by an exact decimal factor using half-up rounding.
     */
    public static function multiply(BrickMoney $amount, BigDecimal|int|string $factor): BrickMoney
    {
        return $amount->multipliedBy(BigDecimal::of($factor), RoundingMode::HalfUp);
    }

    /**
     * Calculate a percentage of an ETB Money amount using half-up rounding.
     */
    public static function percentage(BrickMoney $amount, BigDecimal|int|string $percent): BrickMoney
    {
        $rate = BigDecimal::of($percent)->dividedBy(100, 10, RoundingMode::HalfUp);

        return self::etb($amount->getAmount()->multipliedBy($rate));
    }

    /**
     * Format an ETB amount without converting to float (e.g. "ETB 1,234.50").
     */
    public static function format(BrickMoney|BigDecimal|int|string $amount, bool $withSymbol = true): string
    {
        $decimal = $amount instanceof BrickMoney
            ? Rounding::money($amount->getAmount())
            : Rounding::money($amount);

        $isNegative = $decimal->isNegative();
        $absolute = (string) $decimal->abs();
        [$integerPart, $fractionPart] = explode('.', $absolute);

        $groupedInteger = self::groupThousands($integerPart);
        $formattedNumber = "{$groupedInteger}.{$fractionPart}";

        $prefix = $withSymbol ? self::CURRENCY.' ' : '';

        return ($isNegative ? '-' : '').$prefix.$formattedNumber;
    }

    private static function groupThousands(string $digits): string
    {
        $reversed = strrev($digits);
        $grouped = implode(',', str_split($reversed, 3));

        return strrev($grouped);
    }
}
