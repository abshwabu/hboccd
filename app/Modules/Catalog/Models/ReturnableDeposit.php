<?php

namespace App\Modules\Catalog\Models;

use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $returnable_item_id
 * @property string $deposit_amount
 * @property string $vat_treatment
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 */
class ReturnableDeposit extends Model
{
    use Auditable;

    public const string VAT_INCLUSIVE = 'inclusive';

    public const string VAT_EXCLUSIVE = 'exclusive';

    public const string VAT_NONE = 'none';

    protected $table = 'returnable_deposits';

    protected $fillable = [
        'returnable_item_id',
        'deposit_amount',
        'vat_treatment',
        'effective_from',
        'effective_to',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'returnable_item_id' => 'integer',
            'deposit_amount' => 'string',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<ReturnableItem, $this>
     */
    public function returnableItem(): BelongsTo
    {
        return $this->belongsTo(ReturnableItem::class);
    }
}
