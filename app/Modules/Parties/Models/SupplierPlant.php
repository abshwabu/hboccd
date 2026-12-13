<?php

namespace App\Modules\Parties\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $supplier_id
 * @property string $code
 * @property string $name
 * @property string|null $location
 * @property bool $is_active
 */
class SupplierPlant extends Model
{
    use Auditable;

    protected $table = 'supplier_plants';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'supplier_id',
        'code',
        'name',
        'location',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
