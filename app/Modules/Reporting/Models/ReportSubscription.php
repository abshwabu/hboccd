<?php

namespace App\Modules\Reporting\Models;

use App\Support\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property int $user_id
 * @property string $report_key
 * @property string $frequency
 * @property string $format
 * @property list<string> $recipients
 * @property array<string, mixed>|null $filters_json
 * @property bool $is_active
 * @property CarbonImmutable|null $last_sent_at
 * @property CarbonImmutable|null $next_run_at
 */
class ReportSubscription extends Model
{
    use Auditable;

    public const string FREQ_DAILY = 'daily';

    public const string FREQ_WEEKLY = 'weekly';

    public const string FREQ_MONTHLY = 'monthly';

    public const string FORMAT_PDF = 'pdf';

    public const string FORMAT_XLSX = 'xlsx';

    protected $table = 'report_subscriptions';

    protected $fillable = [
        'branch_id',
        'user_id',
        'report_key',
        'frequency',
        'format',
        'recipients',
        'filters_json',
        'is_active',
        'last_sent_at',
        'next_run_at',
    ];

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'filters_json' => 'array',
            'is_active' => 'boolean',
            'last_sent_at' => 'immutable_datetime',
            'next_run_at' => 'immutable_datetime',
        ];
    }
}
