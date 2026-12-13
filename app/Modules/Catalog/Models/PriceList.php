<?php

namespace App\Modules\Catalog\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $channel
 * @property string|null $tier_code
 * @property bool $is_active
 */
class PriceList extends Model
{
    use Auditable;

    public const string CHANNEL_STANDARD = 'standard';

    public const string CHANNEL_VAN = 'van';

    public const string CHANNEL_TIER = 'tier';

    protected $table = 'price_lists';

    protected $fillable = [
        'name',
        'channel',
        'tier_code',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }
}
