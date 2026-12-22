<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $bank_account_id
 * @property string|null $sender_name
 * @property CarbonImmutable $statement_date
 * @property string $reference
 * @property string|null $description
 * @property string $amount
 * @property string $debit
 * @property string $credit
 * @property int|null $matched_journal_line_id
 * @property CarbonImmutable|null $matched_at
 * @property int|null $matched_by
 * @property string $status
 */
class BankStatementLine extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_UNMATCHED = 'unmatched';

    public const string STATUS_MATCHED = 'matched';

    protected $table = 'bank_statement_lines';

    protected $attributes = [
        'status' => self::STATUS_UNMATCHED,
        'debit' => '0.00',
        'credit' => '0.00',
    ];

    protected $fillable = [
        'branch_id',
        'bank_account_id',
        'sender_name',
        'statement_date',
        'reference',
        'description',
        'amount',
        'debit',
        'credit',
        'matched_journal_line_id',
        'matched_at',
        'matched_by',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'statement_date' => 'immutable_date',
            'amount' => 'decimal:2',
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
            'matched_at' => 'immutable_datetime',
        ];
    }
}
