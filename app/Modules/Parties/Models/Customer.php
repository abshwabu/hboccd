<?php

namespace App\Modules\Parties\Models;

use App\Support\Concerns\Archivable;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string|null $id_number
 * @property string|null $license_no
 * @property string|null $phone
 * @property string|null $address
 * @property int|null $route_id
 * @property string $status
 * @property int|null $price_tier_id
 * @property string $credit_limit
 * @property int $terms_days
 * @property CarbonInterface|null $credit_blocked_at
 * @property string|null $notes
 * @property int|null $created_by
 * @property CarbonInterface|null $archived_at
 */
class Customer extends Model
{
    use Archivable;
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_ACCOUNT = 'account';

    public const string TYPE_OTHER_PARTY = 'other_party';

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_BLOCKED = 'blocked';

    public const string STATUS_CLOSED = 'closed';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_ACCOUNT,
        self::TYPE_OTHER_PARTY,
    ];

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ACTIVE,
        self::STATUS_BLOCKED,
        self::STATUS_CLOSED,
    ];

    protected $table = 'customers';

    protected $attributes = [
        'type' => self::TYPE_ACCOUNT,
        'status' => self::STATUS_PENDING,
        'credit_limit' => '0.00',
        'terms_days' => 0,
    ];

    protected $fillable = [
        'branch_id',
        'code',
        'name',
        'type',
        'id_number',
        'license_no',
        'phone',
        'address',
        'route_id',
        'status',
        'price_tier_id',
        'credit_limit',
        'terms_days',
        'credit_blocked_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'terms_days' => 'integer',
            'credit_blocked_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $customer): void {
            if ($customer->created_by === null && is_numeric(auth()->id())) {
                $customer->created_by = (int) auth()->id();
            }
        });

        static::saving(static function (self $customer): void {
            if (! in_array($customer->type, self::TYPES, true)) {
                throw new InvalidArgumentException(
                    "Invalid customer type [{$customer->type}]. Walk-in customers must use WalkInParty and are never stored in customers."
                );
            }

            if (! in_array($customer->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Invalid customer status [{$customer->status}].");
            }
        });
    }

    /**
     * @return BelongsTo<Route, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class, 'route_id');
    }

    /**
     * @return HasMany<CustomerVehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(CustomerVehicle::class);
    }

    /**
     * @return HasMany<AuthorisedCollector, $this>
     */
    public function authorisedCollectors(): HasMany
    {
        return $this->hasMany(AuthorisedCollector::class);
    }

    /**
     * @return HasMany<AuthorisedCollector, $this>
     */
    public function activeCollectors(): HasMany
    {
        return $this->hasMany(AuthorisedCollector::class)->where('is_active', true);
    }

    /**
     * @return HasMany<CustomerTermChange, $this>
     */
    public function termChanges(): HasMany
    {
        return $this->hasMany(CustomerTermChange::class)->orderByDesc('effective_from')->orderByDesc('id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
