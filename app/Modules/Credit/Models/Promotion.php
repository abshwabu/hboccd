<?php

namespace App\Modules\Credit\Models;

use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property string $name
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $rule_type
 * @property array<string, mixed> $params
 * @property list<int>|null $product_scope
 * @property list<int>|null $customer_scope
 * @property int $priority
 * @property bool $stackable
 * @property string $status
 * @property string|null $description
 */
class Promotion extends Model
{
    use Auditable;

    public const string RULE_PERCENT_DISCOUNT = 'percent_discount';

    public const string RULE_FREE_CASES = 'free_cases';

    public const string RULE_FIXED_PRICE = 'fixed_price';

    /** @var list<string> */
    public const array RULE_TYPES = [
        self::RULE_PERCENT_DISCOUNT,
        self::RULE_FREE_CASES,
        self::RULE_FIXED_PRICE,
    ];

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_PAUSED = 'paused';

    public const string STATUS_ENDED = 'ended';

    protected $table = 'promotions';

    protected $attributes = [
        'priority' => 100,
        'stackable' => false,
        'status' => self::STATUS_ACTIVE,
    ];

    protected $fillable = [
        'branch_id',
        'name',
        'starts_at',
        'ends_at',
        'rule_type',
        'params',
        'product_scope',
        'customer_scope',
        'priority',
        'stackable',
        'status',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'params' => 'array',
            'product_scope' => 'array',
            'customer_scope' => 'array',
            'priority' => 'integer',
            'stackable' => 'boolean',
        ];
    }
}
