<?php

namespace App\Modules\Receiving\Models;

use App\Models\User;
use App\Support\Concerns\Auditable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $template_id
 * @property string $subject_type
 * @property int $subject_id
 * @property array<string, array{checked: bool, note: string|null}> $answers
 * @property bool $is_complete
 * @property int|null $completed_by
 * @property CarbonImmutable|null $completed_at
 * @property-read ChecklistTemplate $template
 * @property-read User|null $completedBy
 */
class ChecklistRun extends Model
{
    use Auditable;
    use BelongsToBranch;

    protected $table = 'checklist_runs';

    protected $fillable = [
        'branch_id',
        'template_id',
        'subject_type',
        'subject_id',
        'answers',
        'is_complete',
        'completed_by',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'answers' => 'array',
            'is_complete' => 'boolean',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ChecklistTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(ChecklistTemplate::class, 'template_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
