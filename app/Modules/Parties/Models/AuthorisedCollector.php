<?php

namespace App\Modules\Parties\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $name
 * @property string $id_number
 * @property string|null $phone
 * @property bool $is_active
 */
class AuthorisedCollector extends Model
{
    use Auditable;

    protected $table = 'authorised_collectors';

    protected $fillable = [
        'customer_id',
        'name',
        'id_number',
        'phone',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
