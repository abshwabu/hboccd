<?php

use App\Support\Money;
use App\Support\Rounding;
use Brick\Math\BigDecimal;

it('rounds money half-up to 2 decimal places including .005 edge cases', function (): void {
    expect((string) Rounding::money('0.005'))->toBe('0.01')
        ->and((string) Rounding::money('1.005'))->toBe('1.01')
        ->and((string) Rounding::money('2.005'))->toBe('2.01')
        ->and((string) Rounding::money('10.005'))->toBe('10.01')
        ->and((string) Rounding::money('10.0049'))->toBe('10.00')
        ->and((string) Rounding::money('10.015'))->toBe('10.02')
        ->and((string) Rounding::money('-0.005'))->toBe('-0.01')
        ->and((string) Rounding::money('-10.005'))->toBe('-10.01')
        ->and(Rounding::moneyString(150))->toBe('150.00');
});

it('rounds bottler unit prices half-up to 4 decimal places including .00005 edge cases', function (): void {
    expect((string) Rounding::unitPrice('0.00005'))->toBe('0.0001')
        ->and((string) Rounding::unitPrice('1.00005'))->toBe('1.0001')
        ->and((string) Rounding::unitPrice('2.00005'))->toBe('2.0001')
        ->and((string) Rounding::unitPrice('-0.00005'))->toBe('-0.0001')
        ->and((string) Rounding::unitPrice('42.12345'))->toBe('42.1235')
        ->and((string) Rounding::unitPrice('42.12344'))->toBe('42.1234')
        ->and((string) Rounding::unitPrice(BigDecimal::of('19.99995')))->toBe('20.0000')
        ->and(Rounding::unitPriceString('12.5'))->toBe('12.5000');
});

it('creates, sums, multiplies, and calculates percentages in ETB using brick/money', function (): void {
    $a = Money::etb('1000.00');
    $excise = Money::percentage($a, '25');
    $vatBase = Money::sum($a, $excise);
    $vat = Money::percentage($vatBase, '15');
    $gross = Money::sum($vatBase, $vat);
    $wht = Money::percentage($a, '3');
    $payable = $gross->minus($wht);

    expect($a->getCurrency()->getCurrencyCode())->toBe('ETB')
        ->and((string) $excise->getAmount())->toBe('250.00')
        ->and((string) $vat->getAmount())->toBe('187.50')
        ->and((string) $gross->getAmount())->toBe('1437.50')
        ->and((string) $wht->getAmount())->toBe('30.00')
        ->and((string) $payable->getAmount())->toBe('1407.50')
        ->and((string) Money::fromMinor(12550)->getAmount())->toBe('125.50')
        ->and((string) Money::multiply(Money::etb('10.00'), '1.155')->getAmount())->toBe('11.55')
        ->and(Money::zero()->isZero())->toBeTrue();
});

it('formats ETB amounts cleanly without float conversion', function (): void {
    expect(Money::format(Money::etb('0')))->toBe('ETB 0.00')
        ->and(Money::format(Money::etb('1234.5')))->toBe('ETB 1,234.50')
        ->and(Money::format('12345678901234.56'))->toBe('ETB 12,345,678,901,234.56')
        ->and(Money::format('-9876.545'))->toBe('-ETB 9,876.55')
        ->and(Money::format(Money::etb('500'), withSymbol: false))->toBe('500.00');
});
