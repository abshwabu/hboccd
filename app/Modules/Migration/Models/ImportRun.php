<?php

namespace App\Modules\Migration\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property string $type
 * @property string $file_path
 * @property string $mode
 * @property string $status
 * @property int $total_rows
 * @property int $ok_rows
 * @property int $error_rows
 * @property int|null $started_by
 * @property CarbonInterface|null $finished_at
 * @property array<string, mixed>|null $summary
 */
class ImportRun extends Model
{
    use Auditable;

    public const string MODE_DRY_RUN = 'dry_run';

    public const string MODE_COMMIT = 'commit';

    public const string STATUS_PENDING = 'pending';

    public const string STATUS_VALIDATED = 'validated';

    public const string STATUS_PROCESSING = 'processing';

    public const string STATUS_COMPLETED = 'completed';

    public const string STATUS_COMPLETED_WITH_ERRORS = 'completed_with_errors';

    public const string STATUS_FAILED = 'failed';

    protected $table = 'import_runs';

    protected $fillable = [
        'branch_id',
        'type',
        'file_path',
        'mode',
        'status',
        'total_rows',
        'ok_rows',
        'error_rows',
        'started_by',
        'finished_at',
        'summary',
    ];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'ok_rows' => 'integer',
            'error_rows' => 'integer',
            'finished_at' => 'datetime',
            'summary' => 'array',
        ];
    }

    /**
     * @return HasMany<ImportError, $this>
     */
    public function errors(): HasMany
    {
        return $this->hasMany(ImportError::class, 'run_id')->orderBy('row_number')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }
}
