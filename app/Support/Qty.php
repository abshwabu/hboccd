<?php

namespace App\Support;

use BadMethodCallException;
use InvalidArgumentException;

/**
 * Immutable quantity value object stored in integer base units.
 *
 * @method static self cases(int $cases, int $unitsPerCase, int $loose = 0)
 * @method static self units(int $n, ?int $unitsPerCase = null)
 * @method int cases(?int $unitsPerCase = null)
 * @method int units()
 */
final readonly class Qty
{
    private function __construct(
        private int $baseUnits,
        private ?int $unitsPerCase = null,
    ) {
        if ($unitsPerCase !== null && $unitsPerCase <= 0) {
            throw new InvalidArgumentException('Units per case must be a positive integer.');
        }
    }

    /**
     * Construct a quantity from full cases, pack size (units per case), and optional loose units.
     */
    public static function fromCases(int $cases, int $unitsPerCase, int $loose = 0): self
    {
        if ($unitsPerCase <= 0) {
            throw new InvalidArgumentException('Units per case must be a positive integer.');
        }

        return new self(($cases * $unitsPerCase) + $loose, $unitsPerCase);
    }

    /**
     * Construct a quantity directly from integer base units.
     */
    public static function fromUnits(int $n, ?int $unitsPerCase = null): self
    {
        return new self($n, $unitsPerCase);
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    public static function __callStatic(string $name, array $arguments): self
    {
        return match ($name) {
            'cases' => self::callStaticCases($arguments),
            'units' => self::callStaticUnits($arguments),
            default => throw new BadMethodCallException("Static method Qty::{$name}() does not exist."),
        };
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $name, array $arguments): int
    {
        return match ($name) {
            'cases' => $this->casesCount($this->extractOptionalInt($arguments, 0, 'unitsPerCase')),
            'units' => $this->totalUnits(),
            default => throw new BadMethodCallException("Method Qty::{$name}() does not exist."),
        };
    }

    /**
     * Return the whole number of cases for the given (or stored) pack size.
     */
    public function casesCount(?int $unitsPerCase = null): int
    {
        return intdiv($this->baseUnits, $this->resolveUnitsPerCase($unitsPerCase));
    }

    /**
     * Return the remaining loose units after whole cases.
     */
    public function loose(?int $unitsPerCase = null): int
    {
        return $this->baseUnits % $this->resolveUnitsPerCase($unitsPerCase);
    }

    /**
     * Return the total integer base units.
     */
    public function totalUnits(): int
    {
        return $this->baseUnits;
    }

    public function add(self $other): self
    {
        return new self(
            $this->baseUnits + $other->baseUnits,
            $this->unitsPerCase ?? $other->unitsPerCase,
        );
    }

    public function sub(self $other): self
    {
        return new self(
            $this->baseUnits - $other->baseUnits,
            $this->unitsPerCase ?? $other->unitsPerCase,
        );
    }

    public function isNegative(): bool
    {
        return $this->baseUnits < 0;
    }

    public function isZero(): bool
    {
        return $this->baseUnits === 0;
    }

    public function isPositive(): bool
    {
        return $this->baseUnits > 0;
    }

    public function equals(self $other): bool
    {
        return $this->baseUnits === $other->baseUnits;
    }

    private function resolveUnitsPerCase(?int $unitsPerCase): int
    {
        $resolved = $unitsPerCase ?? $this->unitsPerCase;

        if ($resolved === null || $resolved <= 0) {
            throw new InvalidArgumentException('A positive units-per-case pack size is required.');
        }

        return $resolved;
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    private static function callStaticCases(array $arguments): self
    {
        if (count($arguments) < 2 || ! is_int($arguments[0]) || ! is_int($arguments[1])) {
            throw new InvalidArgumentException('Qty::cases() expects (int $cases, int $unitsPerCase, int $loose = 0).');
        }

        $loose = $arguments[2] ?? 0;
        if (! is_int($loose)) {
            throw new InvalidArgumentException('Qty::cases() loose units must be an integer.');
        }

        return self::fromCases($arguments[0], $arguments[1], $loose);
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    private static function callStaticUnits(array $arguments): self
    {
        if (count($arguments) < 1 || ! is_int($arguments[0])) {
            throw new InvalidArgumentException('Qty::units() expects (int $n, ?int $unitsPerCase = null).');
        }

        $unitsPerCase = $arguments[1] ?? null;
        if ($unitsPerCase !== null && ! is_int($unitsPerCase)) {
            throw new InvalidArgumentException('Qty::units() unitsPerCase must be an integer or null.');
        }

        return self::fromUnits($arguments[0], $unitsPerCase);
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    private function extractOptionalInt(array $arguments, int $index, string $name): ?int
    {
        if (! array_key_exists($index, $arguments) || $arguments[$index] === null) {
            return null;
        }

        if (! is_int($arguments[$index])) {
            throw new InvalidArgumentException("Argument {$name} must be an integer or null.");
        }

        return $arguments[$index];
    }
}
