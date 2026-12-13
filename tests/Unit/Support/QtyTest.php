<?php

use App\Support\Qty;

it('constructs quantities from cases and loose units and converts back', function (): void {
    $bulk = Qty::cases(1650, 24);
    $mixed = Qty::cases(5, 24, 7);

    expect($bulk->units())->toBe(39600)
        ->and($bulk->cases())->toBe(1650)
        ->and($bulk->loose())->toBe(0)
        ->and($mixed->units())->toBe(127)
        ->and($mixed->cases())->toBe(5)
        ->and($mixed->loose())->toBe(7)
        ->and($mixed->isNegative())->toBeFalse()
        ->and($mixed->isPositive())->toBeTrue()
        ->and($mixed->isZero())->toBeFalse();
});

it('normalizes loose units exceeding a full case', function (): void {
    $qty = Qty::cases(1, 24, 30);

    expect($qty->units())->toBe(54)
        ->and($qty->cases())->toBe(2)
        ->and($qty->loose())->toBe(6);
});

it('constructs from raw base units and converts with an explicit pack size', function (): void {
    $qty = Qty::units(50);

    expect($qty->units())->toBe(50)
        ->and($qty->cases(12))->toBe(4)
        ->and($qty->loose(12))->toBe(2);
});

it('supports add, sub, equality, and negative detection', function (): void {
    $load = Qty::cases(5, 24);
    $topUp = Qty::cases(1, 24, 6);
    $returned = Qty::cases(2, 24, 10);

    $sold = $load->add($topUp)->sub($returned);
    $shortage = Qty::units(10, 24)->sub(Qty::units(15, 24));

    expect($sold->units())->toBe(92)
        ->and($sold->cases())->toBe(3)
        ->and($sold->loose())->toBe(20)
        ->and($sold->equals(Qty::units(92)))->toBeTrue()
        ->and($shortage->units())->toBe(-5)
        ->and($shortage->isNegative())->toBeTrue()
        ->and($shortage->cases())->toBe(0)
        ->and($shortage->loose())->toBe(-5);
});

it('throws on invalid pack sizes or missing pack size when converting to cases', function (): void {
    expect(fn (): Qty => Qty::cases(1, 0))->toThrow(InvalidArgumentException::class)
        ->and(fn (): Qty => Qty::cases(1, -24))->toThrow(InvalidArgumentException::class)
        ->and(fn (): int => Qty::units(10)->cases())->toThrow(InvalidArgumentException::class)
        ->and(fn (): int => Qty::units(10)->loose())->toThrow(InvalidArgumentException::class);
});
