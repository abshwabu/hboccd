<?php

namespace App\Modules\Finance\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property int|null $parent_id
 * @property int|null $bank_account_id
 * @property bool $is_postable
 * @property bool $is_active
 */
class Account extends Model
{
    use Auditable;

    public const string TYPE_ASSET = 'asset';

    public const string TYPE_LIABILITY = 'liability';

    public const string TYPE_EQUITY = 'equity';

    public const string TYPE_INCOME = 'income';

    public const string TYPE_EXPENSE = 'expense';

    protected $table = 'accounts';

    protected $attributes = [
        'is_postable' => true,
        'is_active' => true,
    ];

    protected $fillable = [
        'code',
        'name',
        'type',
        'parent_id',
        'bank_account_id',
        'is_postable',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_postable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
