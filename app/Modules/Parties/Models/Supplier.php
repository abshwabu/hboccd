<?php

namespace App\Modules\Parties\Models;

use App\Support\Concerns\Archivable;
use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string|null $contact
 * @property string|null $terms
 * @property bool $is_active
 */
class Supplier extends Model
{
    use Archivable;
    use Auditable;

    public const string TYPE_BOTTLER = 'bottler';

    public const string TYPE_PLANT = 'plant';

    public const string TYPE_OTHER = 'other';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_BOTTLER,
        self::TYPE_PLANT,
        self::TYPE_OTHER,
    ];

    protected $table = 'suppliers';

    protected $attributes = [
        'type' => self::TYPE_OTHER,
        'is_active' => true,
    ];

    protected $fillable = [
        'code',
        'name',
        'type',
        'contact',
        'terms',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $supplier): void {
            if (! in_array($supplier->type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid supplier type [{$supplier->type}].");
            }
        });
    }

    /**
     * @return HasMany<SupplierPlant, $this>
     */
    public function plants(): HasMany
    {
        return $this->hasMany(SupplierPlant::class);
    }
}
