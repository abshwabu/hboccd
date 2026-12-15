<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $expense_no
 * @property int $branch_id
 * @property string $category
 * @property string $account_code
 * @property string $payment_method
 * @property string $amount
 * @property string|null $receipt_attachment
 * @property string $description
 * @property string $status
 * @property int $created_by
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $journal_id
 */
class OperatingExpense extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_POSTED = 'posted';

    public const string STATUS_REJECTED = 'rejected';

    protected $table = 'operating_expenses';

    protected $attributes = [
        'account_code' => '6070',
        'payment_method' => 'petty_cash',
        'status' => self::STATUS_DRAFT,
    ];

    protected $fillable = [
        'expense_no',
        'branch_id',
        'category',
        'account_code',
        'payment_method',
        'amount',
        'receipt_attachment',
        'description',
        'status',
        'created_by',
        'approved_by',
        'approved_at',
        'journal_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'approved_at' => 'immutable_datetime',
        ];
    }
}
