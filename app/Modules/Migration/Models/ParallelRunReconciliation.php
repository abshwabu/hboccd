<?php

namespace App\Modules\Migration\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property CarbonImmutable $run_date
 * @property int $paper_stock_cases
 * @property int $system_stock_cases
 * @property int $stock_diff_cases
 * @property string $paper_cash_etb
 * @property string $system_cash_etb
 * @property string $cash_diff_etb
 * @property int $paper_empties_cases
 * @property int $system_empties_cases
 * @property int $empties_diff_cases
 * @property bool $is_matched
 * @property int $recorded_by
 * @property string|null $notes
 */
class ParallelRunReconciliation extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'parallel_run_reconciliations';

    protected $fillable = [
        'branch_id',
        'run_date',
        'paper_stock_cases',
        'system_stock_cases',
        'stock_diff_cases',
        'paper_cash_etb',
        'system_cash_etb',
        'cash_diff_etb',
        'paper_empties_cases',
        'system_empties_cases',
        'empties_diff_cases',
        'is_matched',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'run_date' => 'immutable_date',
            'paper_stock_cases' => 'integer',
            'system_stock_cases' => 'integer',
            'stock_diff_cases' => 'integer',
            'paper_empties_cases' => 'integer',
            'system_empties_cases' => 'integer',
            'empties_diff_cases' => 'integer',
            'is_matched' => 'boolean',
        ];
    }
}
