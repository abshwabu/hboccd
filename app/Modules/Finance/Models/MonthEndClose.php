<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property int $fiscal_period_id
 * @property array<string, bool> $checklist
 * @property string $status
 * @property int|null $signed_off_by
 * @property CarbonImmutable|null $signed_off_at
 * @property string|null $notes
 */
class MonthEndClose extends Model
{
    use Auditable;

    public const string STATUS_IN_PROGRESS = 'in_progress';

    public const string STATUS_SIGNED_OFF = 'signed_off';

    /** @var list<string> */
    public const array REQUIRED_ITEMS = [
        'supplier_accounts_reconciled',
        'stock_value_reconciled',
        'empties_value_reconciled',
        'bank_balances_reconciled',
    ];

    protected $table = 'month_end_closes';

    protected $attributes = [
        'status' => self::STATUS_IN_PROGRESS,
    ];

    protected $fillable = [
        'branch_id',
        'fiscal_period_id',
        'checklist',
        'status',
        'signed_off_by',
        'signed_off_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'checklist' => 'array',
            'signed_off_at' => 'immutable_datetime',
        ];
    }
}
