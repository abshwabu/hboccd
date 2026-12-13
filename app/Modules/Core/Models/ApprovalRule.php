<?php

namespace App\Modules\Core\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $document_type
 * @property int|null $branch_id
 * @property string $min_value
 * @property string|null $max_value
 * @property list<string> $steps
 * @property bool $is_active
 */
class ApprovalRule extends Model
{
    use Auditable;

    protected $table = 'approval_rules';

    protected $fillable = [
        'document_type',
        'branch_id',
        'min_value',
        'max_value',
        'steps',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'min_value' => 'string',
            'max_value' => 'string',
            'steps' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
