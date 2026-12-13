<?php

namespace App\Modules\Catalog\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 */
class ReturnableItem extends Model
{
    use Auditable;

    public const string TYPE_BOTTLE = 'bottle';

    public const string TYPE_CRATE = 'crate';

    public const string TYPE_PALLET = 'pallet';

    protected $table = 'returnable_items';

    protected $fillable = [
        'code',
        'name',
        'type',
    ];

    /**
     * @return HasMany<ReturnableDeposit, $this>
     */
    public function deposits(): HasMany
    {
        return $this->hasMany(ReturnableDeposit::class);
    }

    /**
     * @return HasMany<ReturnableLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(ReturnableLink::class);
    }
}
