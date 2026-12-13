<?php

namespace App\Modules\Catalog\Models;

use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $class_id
 * @property string $rate_pct
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 */
class ExciseClassRate extends Model
{
    use Auditable;

    protected $table = 'excise_class_rates';

    protected $fillable = [
        'class_id',
        'rate_pct',
        'effective_from',
        'effective_to',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'class_id' => 'integer',
            'rate_pct' => 'string',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<ExciseClass, $this>
     */
    public function exciseClass(): BelongsTo
    {
        return $this->belongsTo(ExciseClass::class, 'class_id');
    }
}
