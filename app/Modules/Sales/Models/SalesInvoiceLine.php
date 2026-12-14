<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $sales_invoice_id
 * @property string $line_type
 * @property int|null $product_id
 * @property int|null $returnable_item_id
 * @property string|null $description
 * @property int $qty
 * @property string $unit
 * @property string $unit_price
 * @property string $amount
 * @property-read SalesInvoice $invoice
 */
class SalesInvoiceLine extends Model
{
    public const string TYPE_GOODS = 'goods';

    public const string TYPE_DEPOSIT = 'deposit';

    public const string TYPE_EMPTIES_CREDIT = 'empties_credit';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_GOODS,
        self::TYPE_DEPOSIT,
        self::TYPE_EMPTIES_CREDIT,
    ];

    protected $table = 'sales_invoice_lines';

    protected $fillable = [
        'sales_invoice_id',
        'line_type',
        'product_id',
        'returnable_item_id',
        'description',
        'qty',
        'unit',
        'unit_price',
        'amount',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $line): void {
            if (! in_array($line->line_type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid sales invoice line_type [{$line->line_type}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'unit_price' => 'decimal:4',
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<SalesInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }
}
