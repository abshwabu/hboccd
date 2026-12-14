<?php

namespace App\Modules\Warehouse\Models;

use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_id
 * @property string $batch_code
 * @property CarbonImmutable|null $production_date
 * @property CarbonImmutable $expiry_date
 * @property CarbonInterface|null $blocked_at
 * @property string|null $blocked_reason
 */
class Batch extends Model
{
    use Auditable;

    protected $table = 'batches';

    protected $fillable = [
        'product_id',
        'batch_code',
        'production_date',
        'expiry_date',
        'blocked_at',
        'blocked_reason',
    ];

    protected function casts(): array
    {
        return [
            'production_date' => 'immutable_date',
            'expiry_date' => 'immutable_date',
            'blocked_at' => 'datetime',
        ];
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    public function isExpired(?CarbonInterface $asOf = null): bool
    {
        $today = $asOf !== null
            ? CarbonImmutable::instance($asOf)->startOfDay()
            : CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();

        return $this->expiry_date->lessThanOrEqualTo($today);
    }

    public function remainingShelfLifeDays(?CarbonInterface $asOf = null): int
    {
        $today = $asOf !== null
            ? CarbonImmutable::instance($asOf)->startOfDay()
            : CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();

        return (int) $today->diffInDays($this->expiry_date, false);
    }

    public function block(string $reason): void
    {
        $this->forceFill([
            'blocked_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
            'blocked_reason' => $reason,
        ])->save();
    }

    public function unblock(): void
    {
        $this->forceFill([
            'blocked_at' => null,
            'blocked_reason' => null,
        ])->save();
    }
}
