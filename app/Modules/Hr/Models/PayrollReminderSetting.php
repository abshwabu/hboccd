<?php

namespace App\Modules\Hr\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $day_of_month
 * @property string $reminder_time
 * @property bool $is_enabled
 * @property string|null $last_reminded_period
 * @property int|null $updated_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class PayrollReminderSetting extends Model
{
    protected $table = 'payroll_reminder_settings';

    protected $attributes = [
        'day_of_month' => 25,
        'reminder_time' => '09:00',
        'is_enabled' => true,
    ];

    protected $fillable = [
        'branch_id',
        'day_of_month',
        'reminder_time',
        'is_enabled',
        'last_reminded_period',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'day_of_month' => 'integer',
            'is_enabled' => 'boolean',
        ];
    }

    public static function forBranch(int $branchId): self
    {
        /** @var self $setting */
        $setting = self::query()->firstOrCreate(
            ['branch_id' => $branchId],
            [
                'day_of_month' => 25,
                'reminder_time' => '09:00',
                'is_enabled' => true,
            ],
        );

        return $setting;
    }
}
