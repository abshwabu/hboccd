<?php

namespace App\Modules\Migration\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $document_type
 * @property string $original_number
 * @property CarbonImmutable $original_date
 * @property CarbonImmutable $entered_at
 * @property bool $within_24h
 * @property string $reason
 * @property int $entered_by
 */
class DowntimeEntry extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'downtime_entries';

    protected $fillable = [
        'branch_id',
        'document_type',
        'original_number',
        'original_date',
        'entered_at',
        'within_24h',
        'reason',
        'entered_by',
    ];

    protected function casts(): array
    {
        return [
            'original_date' => 'immutable_date',
            'entered_at' => 'immutable_datetime',
            'within_24h' => 'boolean',
        ];
    }
}
