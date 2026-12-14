<?php

namespace App\Modules\Warehouse\Models;

use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $metric
 * @property string $period
 * @property string $value
 * @property string|null $target
 * @property array<string, mixed>|null $metadata
 */
class KpiSnapshot extends Model
{
    use BelongsToBranch;

    public const string METRIC_COUNT_ACCURACY_PCT = 'count_accuracy_pct';

    public const string METRIC_BREAKAGE_RATE_PCT = 'breakage_rate_pct';

    protected $table = 'kpi_snapshots';

    protected $fillable = [
        'branch_id',
        'metric',
        'period',
        'value',
        'target',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }
}
