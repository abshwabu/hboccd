<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $asset_code
 * @property string $name
 * @property string $category
 * @property CarbonImmutable $acquisition_date
 * @property string $cost
 * @property string $salvage_value
 * @property int $useful_life_months
 * @property string $accumulated_depreciation
 * @property string $status
 */
class FixedAsset extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_DISPOSED = 'disposed';

    protected $table = 'fixed_assets';

    protected $attributes = [
        'salvage_value' => '0.00',
        'accumulated_depreciation' => '0.00',
        'status' => self::STATUS_ACTIVE,
    ];

    protected $fillable = [
        'branch_id',
        'asset_code',
        'name',
        'category',
        'acquisition_date',
        'cost',
        'salvage_value',
        'useful_life_months',
        'accumulated_depreciation',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'acquisition_date' => 'immutable_date',
            'cost' => 'decimal:2',
            'salvage_value' => 'decimal:2',
            'useful_life_months' => 'integer',
            'accumulated_depreciation' => 'decimal:2',
        ];
    }
}
