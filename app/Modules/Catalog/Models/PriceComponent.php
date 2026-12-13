<?php

namespace App\Modules\Catalog\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property string $bottler_unit_price
 * @property string $service_charge_per_case
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property int|null $proposed_by
 * @property int|null $approved_by
 */
class PriceComponent extends Model
{
    use Auditable;

    protected $table = 'price_components';

    protected $fillable = [
        'product_id',
        'bottler_unit_price',
        'service_charge_per_case',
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
            'product_id' => 'integer',
            'bottler_unit_price' => 'string',
            'service_charge_per_case' => 'string',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
            'proposed_by' => 'integer',
            'approved_by' => 'integer',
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
