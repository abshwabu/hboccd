<?php

namespace App\Modules\Warehouse\Models;

use App\Support\Concerns\Archivable;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property bool $is_active
 */
class Zone extends Model
{
    use Archivable;
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_MAIN = 'main';

    public const string TYPE_SUB_MAIN = 'sub_main';

    public const string TYPE_RECEIVING = 'receiving';

    public const string TYPE_LOADING_BAY = 'loading_bay';

    public const string TYPE_QUARANTINE = 'quarantine';

    public const string TYPE_EMPTIES = 'empties';

    public const string TYPE_EXPIRED_HOLD = 'expired_hold';

    public const string TYPE_RETURNS = 'returns';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_MAIN,
        self::TYPE_SUB_MAIN,
        self::TYPE_RECEIVING,
        self::TYPE_LOADING_BAY,
        self::TYPE_QUARANTINE,
        self::TYPE_EMPTIES,
        self::TYPE_EXPIRED_HOLD,
        self::TYPE_RETURNS,
    ];

    protected $table = 'zones';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'branch_id',
        'code',
        'name',
        'type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $zone): void {
            if (! in_array($zone->type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid warehouse zone type [{$zone->type}].");
            }
        });
    }

    /**
     * @return HasMany<Location, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }
}
