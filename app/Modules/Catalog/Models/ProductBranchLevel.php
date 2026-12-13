<?php

namespace App\Modules\Catalog\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property int $branch_id
 * @property int $min_level_units
 * @property int $max_level_units
 */
class ProductBranchLevel extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'product_branch_levels';

    protected $fillable = [
        'product_id',
        'branch_id',
        'min_level_units',
        'max_level_units',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'branch_id' => 'integer',
            'min_level_units' => 'integer',
            'max_level_units' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
