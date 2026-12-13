<?php

namespace App\Modules\Parties\DTOs;

use InvalidArgumentException;

/**
 * Value object for walk-in counter buyers (CUS-09).
 * Walk-ins are never persisted in the `customers` table, have no credit, and have no balance.
 */
final readonly class WalkInParty
{
    public string $idNumber;

    public ?string $name;

    public ?string $phone;

    public function __construct(
        string $idNumber,
        ?string $name = null,
        ?string $phone = null,
    ) {
        $trimmedId = trim($idNumber);
        if ($trimmedId === '') {
            throw new InvalidArgumentException('Walk-in party ID number is required at the counter.');
        }

        $trimmedName = $name !== null ? trim($name) : null;
        $trimmedPhone = $phone !== null ? trim($phone) : null;

        $this->idNumber = $trimmedId;
        $this->name = $trimmedName !== '' ? $trimmedName : null;
        $this->phone = $trimmedPhone !== '' ? $trimmedPhone : null;
    }

    public static function atCounter(string $idNumber, ?string $name = null, ?string $phone = null): self
    {
        return new self($idNumber, $name, $phone);
    }

    public function hasCredit(): bool
    {
        return false;
    }

    public function hasBalance(): bool
    {
        return false;
    }

    /**
     * @return array{id_number: string, name: ?string, phone: ?string}
     */
    public function toArray(): array
    {
        return [
            'id_number' => $this->idNumber,
            'name' => $this->name,
            'phone' => $this->phone,
        ];
    }

    /**
     * @param  array{id_number?: string, name?: ?string, phone?: ?string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            idNumber: (string) ($data['id_number'] ?? ''),
            name: $data['name'] ?? null,
            phone: $data['phone'] ?? null,
        );
    }
}
