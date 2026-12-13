<?php

namespace App\Modules\Parties\Models;

use App\Support\Concerns\Archivable;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $bank_id
 * @property string $account_name
 * @property string $account_no
 * @property string $type
 * @property bool $is_active
 */
class BankAccount extends Model
{
    use Archivable;
    use Auditable;
    use BelongsToBranch;

    public const string TYPE_COMPANY = 'company';

    public const string TYPE_COLLECTION = 'collection';

    /** @var list<string> */
    public const array TYPES = [
        self::TYPE_COMPANY,
        self::TYPE_COLLECTION,
    ];

    protected $table = 'bank_accounts';

    protected $attributes = [
        'type' => self::TYPE_COLLECTION,
        'is_active' => true,
    ];

    protected $fillable = [
        'branch_id',
        'bank_id',
        'account_name',
        'account_no',
        'type',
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
        static::saving(static function (self $account): void {
            if (! in_array($account->type, self::TYPES, true)) {
                throw new InvalidArgumentException("Invalid bank account type [{$account->type}].");
            }
        });
    }

    /**
     * @return BelongsTo<Bank, $this>
     */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }
}
