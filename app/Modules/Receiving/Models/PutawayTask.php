<?php

namespace App\Modules\Receiving\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Contracts\Printable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $goods_receipt_id
 * @property int $goods_receipt_line_id
 * @property int $product_id
 * @property int $batch_id
 * @property int $from_location_id
 * @property int $suggested_location_id
 * @property int|null $confirmed_location_id
 * @property string|null $override_reason
 * @property int $qty_cases
 * @property int $qty_units
 * @property string $status
 * @property int|null $operator_id
 * @property int|null $confirmed_by
 * @property CarbonImmutable|null $confirmed_at
 * @property array<string, mixed> $pallet_label_data
 * @property-read GoodsReceipt $goodsReceipt
 * @property-read GoodsReceiptLine $goodsReceiptLine
 * @property-read User|null $confirmedBy
 * @property-read User|null $operator
 */
class PutawayTask extends Model implements Printable
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_COMPLETED = 'completed';

    protected $table = 'putaway_tasks';

    protected $fillable = [
        'branch_id',
        'goods_receipt_id',
        'goods_receipt_line_id',
        'product_id',
        'batch_id',
        'from_location_id',
        'suggested_location_id',
        'confirmed_location_id',
        'override_reason',
        'qty_cases',
        'qty_units',
        'status',
        'operator_id',
        'confirmed_by',
        'confirmed_at',
        'pallet_label_data',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'confirmed_at' => 'immutable_datetime',
            'pallet_label_data' => 'array',
        ];
    }

    /**
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    /**
     * @return BelongsTo<GoodsReceiptLine, $this>
     */
    public function goodsReceiptLine(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptLine::class, 'goods_receipt_line_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    public function printTemplate(): string
    {
        return 'documents::prints.pallet-label';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPrintData(): array
    {
        return $this->pallet_label_data;
    }
}
