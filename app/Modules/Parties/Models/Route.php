<?php

namespace App\Modules\Parties\Models;

use App\Support\Concerns\Archivable;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class Route extends Model
{
    use Archivable;
    use Auditable;
    use BelongsToBranch;

    protected $table = 'routes';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'branch_id',
        'code',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Outlet, $this>
     */
    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class, 'route_id');
    }
}
