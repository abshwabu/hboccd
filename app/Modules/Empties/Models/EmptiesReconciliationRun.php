<?php

namespace App\Modules\Empties\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $run_no
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property int $opening_balance
 * @property int $bought_qty
 * @property int $delivered_to_customers_qty
 * @property int $collected_from_customers_and_vans_qty
 * @property int $returned_to_bottler_qty
 * @property int $expected_closing_balance
 * @property int $closing_balance
 * @property int $variance_qty
 * @property string $variance_pct
 * @property string $threshold_pct
 * @property bool $exceeded_threshold
 * @property int|null $investigation_id
 * @property array<int, array<string, mixed>>|null $breakdown
 * @property int|null $run_by
 * @property CarbonImmutable $ran_at
 * @property-read User|null $runner
 */
class EmptiesReconciliationRun extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'empties_reconciliation_runs';

    protected $fillable = [
        'branch_id',
        'run_no',
        'period_start',
        'period_end',
        'opening_balance',
        'bought_qty',
        'delivered_to_customers_qty',
        'collected_from_customers_and_vans_qty',
        'returned_to_bottler_qty',
        'expected_closing_balance',
        'closing_balance',
        'variance_qty',
        'variance_pct',
        'threshold_pct',
        'exceeded_threshold',
        'investigation_id',
        'breakdown',
        'run_by',
        'ran_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_date',
            'period_end' => 'immutable_date',
            'opening_balance' => 'integer',
            'bought_qty' => 'integer',
            'delivered_to_customers_qty' => 'integer',
            'collected_from_customers_and_vans_qty' => 'integer',
            'returned_to_bottler_qty' => 'integer',
            'expected_closing_balance' => 'integer',
            'closing_balance' => 'integer',
            'variance_qty' => 'integer',
            'variance_pct' => 'decimal:4',
            'threshold_pct' => 'decimal:4',
            'exceeded_threshold' => 'boolean',
            'investigation_id' => 'integer',
            'breakdown' => 'array',
            'ran_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function runner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by');
    }
}
