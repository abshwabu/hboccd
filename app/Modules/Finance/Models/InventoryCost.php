<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * Weighted-average inventory cost per product per branch (including excise & service charge, excluding recoverable VAT).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property int $qty_on_hand_units
 * @property string $total_cost_etb
 * @property string $weighted_avg_unit_cost
 */
class InventoryCost extends Model
{
    use BelongsToBranch;

    protected $table = 'inventory_costs';

    protected $attributes = [
        'qty_on_hand_units' => 0,
        'total_cost_etb' => '0.00',
        'weighted_avg_unit_cost' => '0.0000',
    ];

    protected $fillable = [
        'branch_id',
        'product_id',
        'qty_on_hand_units',
        'total_cost_etb',
        'weighted_avg_unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'qty_on_hand_units' => 'integer',
            'total_cost_etb' => 'decimal:2',
            'weighted_avg_unit_cost' => 'decimal:4',
        ];
    }
}
