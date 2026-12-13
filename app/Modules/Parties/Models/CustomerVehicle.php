<?php

namespace App\Modules\Parties\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $customer_id
 * @property string $plate
 */
class CustomerVehicle extends Model
{
    use Auditable;

    protected $table = 'customer_vehicles';

    protected $fillable = [
        'customer_id',
        'plate',
    ];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
