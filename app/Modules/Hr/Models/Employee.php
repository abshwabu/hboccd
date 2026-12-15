<?php

namespace App\Modules\Hr\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $employee_no
 * @property int $branch_id
 * @property string $full_name
 * @property string $position
 * @property string $department
 * @property CarbonImmutable $hire_date
 * @property string $contract_type
 * @property string $status
 * @property CarbonImmutable|null $terminated_at
 * @property int|null $user_id
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $emergency_contact_name
 * @property string|null $emergency_contact_phone
 * @property string|null $bank_account_ref
 * @property string|null $id_number
 * @property string|null $pension_no
 * @property string $base_salary
 * @property-read User|null $user
 */
class Employee extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_ON_LEAVE = 'on_leave';

    public const string STATUS_TERMINATED = 'terminated';

    /** @var list<string> */
    public const array STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_ON_LEAVE,
        self::STATUS_TERMINATED,
    ];

    protected $table = 'employees';

    protected $attributes = [
        'contract_type' => 'permanent',
        'status' => self::STATUS_ACTIVE,
        'base_salary' => '0.00',
    ];

    protected $fillable = [
        'employee_no',
        'branch_id',
        'full_name',
        'position',
        'department',
        'hire_date',
        'contract_type',
        'status',
        'terminated_at',
        'user_id',
        'phone',
        'address',
        'emergency_contact_name',
        'emergency_contact_phone',
        'bank_account_ref',
        'id_number',
        'pension_no',
        'base_salary',
    ];

    protected function casts(): array
    {
        return [
            'hire_date' => 'immutable_date',
            'terminated_at' => 'immutable_datetime',
            'base_salary' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(static function (self $employee): void {
            throw new ImmutableDocumentException("Employee {$employee->employee_no} cannot be deleted; terminate the employee instead.");
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
