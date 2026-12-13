<?php

namespace App\Modules\Core\Models;

use App\Models\User;
use App\Support\Concerns\Archivable;
use App\Support\Concerns\BelongsToBranch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Polymorphic private-disk attachment (archivable, never hard-deleted).
 *
 * @property int $id
 * @property int|null $branch_id
 * @property string $attachable_type
 * @property int $attachable_id
 * @property string $disk
 * @property string $path
 * @property string|null $thumbnail_path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $uploaded_by
 * @property CarbonImmutable|null $archived_at
 */
class Attachment extends Model
{
    use Archivable;
    use BelongsToBranch;

    protected $table = 'attachments';

    protected $fillable = [
        'branch_id',
        'attachable_type',
        'attachable_id',
        'disk',
        'path',
        'thumbnail_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'uploaded_by',
        'archived_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'attachable_id' => 'integer',
            'size_bytes' => 'integer',
            'uploaded_by' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
