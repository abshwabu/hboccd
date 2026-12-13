<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Effective-dated setting value record.
 *
 * @property int $id
 * @property string $key
 * @property int|null $branch_id
 * @property mixed $value
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property int|null $changed_by
 */
class Setting extends Model
{
    use Auditable;

    protected $table = 'settings';

    protected $fillable = [
        'key',
        'branch_id',
        'value',
        'effective_from',
        'effective_to',
        'changed_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
            'effective_from' => 'immutable_date',
            'effective_to' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<SettingDefinition, $this>
     */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(SettingDefinition::class, 'key', 'key');
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
