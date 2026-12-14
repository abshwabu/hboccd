<?php

namespace App\Modules\Purchasing\Models;

use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Append-only supplier ledger (invoice, credit_note, payment, withholding).
 * UPDATE and DELETE are blocked by both Eloquent guards and DB triggers.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $supplier_id
 * @property string $entry_type
 * @property CarbonImmutable $entry_date
 * @property string $debit
 * @property string $credit
 * @property string $reference_type
 * @property int $reference_id
 * @property string $reference_no
 * @property int|null $user_id
 * @property string|null $notes
 */
class SupplierLedgerEntry extends Model
{
    use BelongsToBranch;

    public const UPDATED_AT = null;

    public const string TYPE_INVOICE = 'invoice';

    public const string TYPE_CREDIT_NOTE = 'credit_note';

    public const string TYPE_PAYMENT = 'payment';

    public const string TYPE_WITHHOLDING = 'withholding';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_INVOICE,
        self::TYPE_CREDIT_NOTE,
        self::TYPE_PAYMENT,
        self::TYPE_WITHHOLDING,
    ];

    protected $table = 'supplier_ledger';

    protected $fillable = [
        'branch_id',
        'supplier_id',
        'entry_type',
        'entry_date',
        'debit',
        'credit',
        'reference_type',
        'reference_id',
        'reference_no',
        'user_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'immutable_date',
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $entry): void {
            if (! in_array($entry->entry_type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid supplier ledger entry type [{$entry->entry_type}].");
            }
        });

        static::updating(static function (): never {
            throw new ImmutableDocumentException('supplier_ledger is append-only; entries cannot be updated.');
        });

        static::deleting(static function (): never {
            throw new ImmutableDocumentException('supplier_ledger is append-only; entries cannot be deleted.');
        });
    }
}
