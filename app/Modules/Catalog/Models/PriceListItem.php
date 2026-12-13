<?php

namespace App\Modules\Catalog\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $price_list_id
 * @property int $product_id
 * @property int $min_qty_cases
 * @property string $price_pre_vat
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property int|null $proposed_by
 * @property int|null $approved_by
 */
class PriceListItem extends Model
{
    use Auditable;

    protected $table = 'price_list_items';

    protected $fillable = [
        'price_list_id',
        'product_id',
        'min_qty_cases',
        'price_pre_vat',
        'effective_from',
        'effective_to',
        'proposed_by',
        'approved_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_list_id' => 'integer',
            'product_id' => 'integer',
            'min_qty_cases' => 'integer',
            'price_pre_vat' => 'string',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
            'proposed_by' => 'integer',
            'approved_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
