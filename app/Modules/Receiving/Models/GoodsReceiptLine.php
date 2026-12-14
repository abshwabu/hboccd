<?php

namespace App\Modules\Receiving\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $goods_receipt_id
 * @property int $product_id
 * @property int $ordered_qty
 * @property int $delivery_note_qty
 * @property int|null $counted_qty
 * @property int $damaged_qty
 * @property int $accepted_qty
 * @property CarbonImmutable|null $production_date
 * @property CarbonImmutable|null $expiry_date
 * @property string|null $batch_code
 * @property int|null $location_id
 * @property string|null $quality_issue
 * @property string $decision
 * @property bool $shelf_life_flagged
 * @property int|null $remaining_shelf_life_days
 * @property string|null $notes
 * @property string|null $client_uuid
 * @property-read GoodsReceipt $goodsReceipt
 */
class GoodsReceiptLine extends Model
{
    public const string DECISION_ACCEPT = 'accept';

    public const string DECISION_REJECT = 'reject';

    public const string DECISION_QUARANTINE = 'quarantine';

    /**
     * @var list<string>
     */
    public const array DECISIONS = [
        self::DECISION_ACCEPT,
        self::DECISION_REJECT,
        self::DECISION_QUARANTINE,
    ];

    /**
     * @var list<string>
     */
    public const array QUALITY_ISSUES = [
        'broken',
        'leaking',
        'dented',
        'low_fill',
        'label',
        'pallet',
        'other',
    ];

    protected $table = 'goods_receipt_lines';

    protected $fillable = [
        'goods_receipt_id',
        'product_id',
        'ordered_qty',
        'delivery_note_qty',
        'counted_qty',
        'damaged_qty',
        'accepted_qty',
        'production_date',
        'expiry_date',
        'batch_code',
        'location_id',
        'quality_issue',
        'decision',
        'shelf_life_flagged',
        'remaining_shelf_life_days',
        'notes',
        'client_uuid',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'production_date' => 'immutable_date',
            'expiry_date' => 'immutable_date',
            'shelf_life_flagged' => 'boolean',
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
     * Compute accepted_qty = counted_qty - damaged_qty when decision is accept, else 0.
     */
    public static function computeAcceptedQty(int $countedQty, int $damagedQty, string $decision): int
    {
        if ($decision !== self::DECISION_ACCEPT) {
            return 0;
        }

        return max(0, $countedQty - max(0, $damagedQty));
    }
}
