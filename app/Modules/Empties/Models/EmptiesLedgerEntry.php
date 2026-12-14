<?php

namespace App\Modules\Empties\Models;

use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only empties ledger entry. UPDATE and DELETE are blocked at both Eloquent and DB trigger levels.
 *
 * @property int $id
 * @property int $branch_id
 * @property string $party_type
 * @property int|null $party_id
 * @property int $returnable_item_id
 * @property string $condition
 * @property int $qty_delta
 * @property string $value_delta
 * @property string $document_type
 * @property int $document_id
 * @property string|null $document_no
 * @property int|null $user_id
 * @property CarbonImmutable $posted_at
 * @property string|null $notes
 */
class EmptiesLedgerEntry extends Model
{
    use BelongsToBranch;

    public const string PARTY_CUSTOMER = 'customer';

    public const string PARTY_BOTTLER = 'bottler';

    public const string PARTY_VAN = 'van';

    public const string PARTY_WAREHOUSE = 'warehouse';

    /**
     * @var list<string>
     */
    public const array PARTY_TYPES = [
        self::PARTY_CUSTOMER,
        self::PARTY_BOTTLER,
        self::PARTY_VAN,
        self::PARTY_WAREHOUSE,
    ];

    public const string CONDITION_GOOD = 'good';

    public const string CONDITION_DAMAGED = 'damaged';

    public const string CONDITION_FOREIGN = 'foreign';

    public const string CONDITION_BROKEN = 'broken';

    /**
     * @var list<string>
     */
    public const array CONDITIONS = [
        self::CONDITION_GOOD,
        self::CONDITION_DAMAGED,
        self::CONDITION_FOREIGN,
        self::CONDITION_BROKEN,
    ];

    public const UPDATED_AT = null;

    protected $table = 'empties_ledger';

    protected $fillable = [
        'branch_id',
        'party_type',
        'party_id',
        'returnable_item_id',
        'condition',
        'qty_delta',
        'value_delta',
        'document_type',
        'document_id',
        'document_no',
        'user_id',
        'posted_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'posted_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new ImmutableDocumentException('empties_ledger is append-only; UPDATE is forbidden.');
        });

        static::deleting(static function (): void {
            throw new ImmutableDocumentException('empties_ledger is append-only; DELETE is forbidden.');
        });
    }
}
