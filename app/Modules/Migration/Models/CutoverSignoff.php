<?php

namespace App\Modules\Migration\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property CarbonImmutable $cutover_date
 * @property string $status
 * @property int|null $gm_user_id
 * @property CarbonImmutable|null $gm_signed_at
 * @property int|null $finance_user_id
 * @property CarbonImmutable|null $finance_signed_at
 * @property int|null $warehouse_user_id
 * @property CarbonImmutable|null $warehouse_signed_at
 * @property int|null $sales_user_id
 * @property CarbonImmutable|null $sales_signed_at
 * @property CarbonImmutable|null $frozen_at
 * @property CarbonImmutable|null $opened_at
 * @property string|null $notes
 */
class CutoverSignoff extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_OPEN = 'open';

    public const string STATUS_FROZEN = 'frozen';

    public const string STATUS_SIGNED_OFF = 'signed_off';

    public const string STATUS_LIVE = 'live';

    protected $table = 'cutover_signoffs';

    protected $fillable = [
        'branch_id',
        'cutover_date',
        'status',
        'gm_user_id',
        'gm_signed_at',
        'finance_user_id',
        'finance_signed_at',
        'warehouse_user_id',
        'warehouse_signed_at',
        'sales_user_id',
        'sales_signed_at',
        'frozen_at',
        'opened_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'cutover_date' => 'immutable_date',
            'gm_signed_at' => 'immutable_datetime',
            'finance_signed_at' => 'immutable_datetime',
            'warehouse_signed_at' => 'immutable_datetime',
            'sales_signed_at' => 'immutable_datetime',
            'frozen_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime',
        ];
    }
}
