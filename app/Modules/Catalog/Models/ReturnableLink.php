<?php

namespace App\Modules\Catalog\Models;

use App\Support\Concerns\Auditable;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property int $returnable_item_id
 * @property int $qty_per_case
 * @property int|null $empty_case_product_id
 */
class ReturnableLink extends Model
{
    use Auditable;

    protected $table = 'returnable_links';

    protected $fillable = [
        'product_id',
        'returnable_item_id',
        'qty_per_case',
        'empty_case_product_id',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $link): void {
            /** @var Product|null $product */
            $product = Product::query()->find($link->product_id);

            if ($product !== null && ! $product->is_returnable) {
                throw new DomainException("Product [{$product->code}] is non-returnable (e.g. PET) and cannot have returnable links.");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'returnable_item_id' => 'integer',
            'qty_per_case' => 'integer',
            'empty_case_product_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<ReturnableItem, $this>
     */
    public function returnableItem(): BelongsTo
    {
        return $this->belongsTo(ReturnableItem::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function emptyCaseProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'empty_case_product_id');
    }
}
