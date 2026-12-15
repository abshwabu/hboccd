<?php

namespace App\Modules\Credit\Models;

use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only customer prepaid balance ledger.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $customer_id
 * @property string $amount
 * @property string $running_balance
 * @property string $document_type
 * @property int|null $document_id
 * @property string|null $document_no
 * @property string|null $notes
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 */
class CustomerPrepaidEntry extends Model
{
    use BelongsToBranch;

    public const null UPDATED_AT = null;

    protected $table = 'customer_prepaid_entries';

    protected $fillable = [
        'branch_id',
        'customer_id',
        'amount',
        'running_balance',
        'document_type',
        'document_id',
        'document_no',
        'notes',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'running_balance' => 'decimal:2',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new ImmutableDocumentException('customer_prepaid_entries is append-only and cannot be updated.');
        });

        static::deleting(static function (): void {
            throw new ImmutableDocumentException('customer_prepaid_entries is append-only and cannot be deleted.');
        });
    }
}
