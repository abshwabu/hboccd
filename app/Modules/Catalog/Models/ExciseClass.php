<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 */
class ExciseClass extends Model
{
    public const string CODE_SOFT_DRINK = 'SOFT_DRINK';

    public const string CODE_CARBONATED_WATER = 'CARBONATED_WATER';

    public const string CODE_NONE = 'NONE';

    protected $table = 'excise_classes';

    protected $fillable = [
        'code',
        'name',
    ];

    /**
     * @return HasMany<ExciseClassRate, $this>
     */
    public function rates(): HasMany
    {
        return $this->hasMany(ExciseClassRate::class, 'class_id');
    }
}
