<?php

namespace App\Modules\Catalog\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $brand
 * @property int $category_id
 * @property string $pack_size
 * @property int $units_per_case
 * @property string $uom
 * @property string|null $weight_kg
 * @property bool $is_returnable
 * @property int $excise_class_id
 * @property int $shelf_life_days
 * @property int $min_remaining_shelf_life_days
 * @property string $status
 * @property string|null $barcode
 */
class Product extends Model
{
    use Auditable;

    protected $table = 'products';

    protected $fillable = [
        'code',
        'name',
        'brand',
        'category_id',
        'pack_size',
        'units_per_case',
        'uom',
        'weight_kg',
        'is_returnable',
        'excise_class_id',
        'shelf_life_days',
        'min_remaining_shelf_life_days',
        'status',
        'barcode',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'units_per_case' => 'integer',
            'weight_kg' => 'string',
            'is_returnable' => 'boolean',
            'excise_class_id' => 'integer',
            'shelf_life_days' => 'integer',
            'min_remaining_shelf_life_days' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * @return BelongsTo<ExciseClass, $this>
     */
    public function exciseClass(): BelongsTo
    {
        return $this->belongsTo(ExciseClass::class, 'excise_class_id');
    }

    /**
     * @return HasMany<ProductBranchLevel, $this>
     */
    public function branchLevels(): HasMany
    {
        return $this->hasMany(ProductBranchLevel::class);
    }

    /**
     * @return HasMany<PriceComponent, $this>
     */
    public function priceComponents(): HasMany
    {
        return $this->hasMany(PriceComponent::class);
    }

    /**
     * @return HasMany<ReturnableLink, $this>
     */
    public function returnableLinks(): HasMany
    {
        return $this->hasMany(ReturnableLink::class);
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function priceListItems(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }
}
