<?php

namespace App\Modules\Parties\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $type
 * @property string $code
 * @property string $label
 * @property bool $is_active
 */
class ReasonCode extends Model
{
    use Auditable;

    public const string TYPE_STOCK_COUNT = 'stock_count';

    public const string TYPE_SHORT_PICK = 'short_pick';

    public const string TYPE_ADJUSTMENT = 'adjustment';

    public const string TYPE_LOSS = 'loss';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_STOCK_COUNT,
        self::TYPE_SHORT_PICK,
        self::TYPE_ADJUSTMENT,
        self::TYPE_LOSS,
    ];

    protected $table = 'reason_codes';

    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'type',
        'code',
        'label',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $reason): void {
            if (! in_array($reason->type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid reason code type [{$reason->type}].");
            }
        });
    }
}
