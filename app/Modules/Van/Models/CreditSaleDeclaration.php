<?php

namespace App\Modules\Van\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $trip_id
 * @property int $customer_id
 * @property list<array<string, mixed>> $lines
 * @property string $goods_value
 * @property string $deposit_value
 * @property string $empties_credit_value
 * @property string $net_amount
 * @property list<array<string, mixed>>|null $empties_returned_by_customer
 * @property string|null $supporting_invoice_no
 * @property int|null $sales_invoice_id
 * @property string $status
 * @property-read Trip $trip
 */
class CreditSaleDeclaration extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_DECLARED = 'declared';

    public const string STATUS_VERIFIED = 'verified';

    public const string STATUS_INVOICED = 'invoiced';

    public const string STATUS_REJECTED = 'rejected';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_DECLARED,
        self::STATUS_VERIFIED,
        self::STATUS_INVOICED,
        self::STATUS_REJECTED,
    ];

    protected $table = 'credit_sale_declarations';

    protected $attributes = [
        'status' => self::STATUS_DECLARED,
    ];

    protected $fillable = [
        'branch_id',
        'trip_id',
        'customer_id',
        'lines',
        'goods_value',
        'deposit_value',
        'empties_credit_value',
        'net_amount',
        'empties_returned_by_customer',
        'supporting_invoice_no',
        'sales_invoice_id',
        'status',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $decl): void {
            if (! in_array($decl->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid credit sale declaration status [{$decl->status}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'goods_value' => 'decimal:2',
            'deposit_value' => 'decimal:2',
            'empties_credit_value' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'empties_returned_by_customer' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }
}
