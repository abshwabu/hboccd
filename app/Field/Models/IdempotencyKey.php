<?php

namespace App\Field\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only store of executed field command idempotency keys.
 *
 * @property int $id
 * @property string $key
 * @property int $user_id
 * @property string $command_type
 * @property array<string, mixed> $response
 * @property CarbonImmutable $created_at
 */
class IdempotencyKey extends Model
{
    public $timestamps = false;

    protected $table = 'idempotency_keys';

    protected $fillable = [
        'key',
        'user_id',
        'command_type',
        'response',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'response' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
