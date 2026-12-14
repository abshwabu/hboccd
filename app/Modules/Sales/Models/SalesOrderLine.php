<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $sales_order_id
 * @property int $product_id
 * @property int $qty_cases
 * @property int $qty_loose
 * @property string $unit_price_pre_vat
 * @property string $price_source
 * @property string $vat
 * @property string $line_total
 * @property int|null $promotion_id
 * @property-read SalesOrder $order
 */
class SalesOrderLine extends Model
{
    public const string PRICE_SOURCE_TIER = 'tier';

    public const string PRICE_SOURCE_FIXED = 'fixed';

    public const string PRICE_SOURCE_STANDARD = 'standard';

    /** @var list<string> */
    public const array PRICE_SOURCES = [
        self::PRICE_SOURCE_TIER,
        self::PRICE_SOURCE_FIXED,
        self::PRICE_SOURCE_STANDARD,
    ];

    protected $table = 'sales_order_lines';

    protected $fillable = [
        'sales_order_id',
        'product_id',
        'qty_cases',
        'qty_loose',
        'unit_price_pre_vat',
        'price_source',
        'vat',
        'line_total',
        'promotion_id',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $line): void {
            if (! in_array($line->price_source, self::PRICE_SOURCES, true)) {
                throw new InvalidArgumentException("Invalid price_source [{$line->price_source}].");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_cases' => 'integer',
            'qty_loose' => 'integer',
            'unit_price_pre_vat' => 'decimal:4',
            'vat' => 'decimal:2',
            'line_total' => 'decimal:2',
            'promotion_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SalesOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }
}
