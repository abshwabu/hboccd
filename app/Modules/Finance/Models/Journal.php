<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Append-only double-entry journal header. Corrections are reversing journals.
 *
 * @property int $id
 * @property string $journal_no
 * @property int $branch_id
 * @property CarbonImmutable $date
 * @property int|null $fiscal_period_id
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string $status
 * @property int|null $reverses_journal_id
 * @property int|null $reversed_by_journal_id
 * @property string $total_debit
 * @property string $total_credit
 * @property string|null $memo
 * @property int|null $posted_by
 * @property CarbonImmutable $posted_at
 * @property-read Collection<int, JournalLine> $lines
 */
class Journal extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_POSTED = 'posted';

    public const string STATUS_REVERSED = 'reversed';

    protected $table = 'journals';

    protected $attributes = [
        'status' => self::STATUS_POSTED,
    ];

    protected $fillable = [
        'journal_no',
        'branch_id',
        'date',
        'fiscal_period_id',
        'source_type',
        'source_id',
        'status',
        'reverses_journal_id',
        'reversed_by_journal_id',
        'total_debit',
        'total_credit',
        'memo',
        'posted_by',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'total_debit' => 'decimal:2',
            'total_credit' => 'decimal:2',
            'posted_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $journal): void {
            $dirty = array_keys($journal->getDirty());
            $allowed = ['status', 'reverses_journal_id', 'reversed_by_journal_id', 'updated_at'];
            foreach ($dirty as $col) {
                if (! in_array($col, $allowed, true)) {
                    throw new ImmutableDocumentException("Journal {$journal->journal_no} is immutable; post a reversing journal instead.");
                }
            }
        });

        static::deleting(static function (self $journal): void {
            throw new ImmutableDocumentException("Journal {$journal->journal_no} is append-only and cannot be deleted.");
        });
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class, 'journal_id');
    }
}
