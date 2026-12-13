<?php

namespace App\Modules\Catalog\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $type
 */
class ProductCategory extends Model
{
    use Auditable;

    public const string TYPE_FULL_GOODS = 'full_goods';

    public const string TYPE_EMPTY_GOODS = 'empty_goods';

    public const string TYPE_RETURNABLE_ITEM = 'returnable_item';

    protected $table = 'product_categories';

    protected $fillable = [
        'name',
        'type',
    ];

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }
}
