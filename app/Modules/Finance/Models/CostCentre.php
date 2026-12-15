<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $channel
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class CostCentre extends Model
{
    use BelongsToBranch;

    public const string CHANNEL_DEPOT = 'depot';

    public const string CHANNEL_VAN = 'van';

    public const string CHANNEL_DELIVERY = 'delivery';

    public const string CHANNEL_ADMIN = 'admin';

    /** @var list<string> */
    public const array CHANNELS = [
        self::CHANNEL_DEPOT,
        self::CHANNEL_VAN,
        self::CHANNEL_DELIVERY,
        self::CHANNEL_ADMIN,
    ];

    protected $table = 'cost_centres';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'branch_id',
        'channel',
        'code',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
