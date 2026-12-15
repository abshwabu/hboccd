<?php

namespace App\Modules\Hr\Models;

use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use App\Support\Exceptions\ImmutableDocumentException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $run_no
 * @property int $branch_id
 * @property string $period
 * @property CarbonImmutable $pay_date
 * @property string $status
 * @property int|null $proposed_by
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $posted_at
 * @property list<array<string, mixed>>|null $exceptions
 * @property array<string, string>|null $totals
 * @property-read Collection<int, Payslip> $payslips
 */
class PayrollRun extends Model
{
    use Auditable;
    use BelongsToBranch;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_CALCULATED = 'calculated';

    public const string STATUS_APPROVED = 'approved';

    public const string STATUS_POSTED = 'posted';

    protected $table = 'payroll_runs';

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected $fillable = [
        'run_no',
        'branch_id',
        'period',
        'pay_date',
        'status',
        'proposed_by',
        'approved_by',
        'approved_at',
        'posted_at',
        'exceptions',
        'totals',
    ];

    protected function casts(): array
    {
        return [
            'pay_date' => 'immutable_date',
            'approved_at' => 'immutable_datetime',
            'posted_at' => 'immutable_datetime',
            'exceptions' => 'array',
            'totals' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (self $run): void {
            if ($run->getOriginal('status') === self::STATUS_POSTED) {
                throw new ImmutableDocumentException("Posted payroll run {$run->run_no} is immutable.");
            }
        });

        static::deleting(static function (self $run): void {
            if ($run->status === self::STATUS_POSTED) {
                throw new ImmutableDocumentException("Posted payroll run {$run->run_no} cannot be deleted.");
            }
        });
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class, 'payroll_run_id');
    }
}
