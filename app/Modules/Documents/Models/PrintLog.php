<?php

namespace App\Modules\Documents\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property string $document_type
 * @property int $document_id
 * @property int $user_id
 * @property CarbonImmutable $printed_at
 * @property int $copy_number
 * @property array<string, mixed>|null $frozen_payload
 */
class PrintLog extends Model
{
    protected $table = 'print_logs';

    protected $fillable = [
        'branch_id',
        'document_type',
        'document_id',
        'user_id',
        'printed_at',
        'copy_number',
        'frozen_payload',
    ];

    protected function casts(): array
    {
        return [
            'printed_at' => 'immutable_datetime',
            'copy_number' => 'integer',
            'frozen_payload' => 'array',
        ];
    }
}
