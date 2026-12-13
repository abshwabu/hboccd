<?php

namespace App\Modules\Migration\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $run_id
 * @property int $row_number
 * @property string|null $column
 * @property string $severity
 * @property string $message
 * @property array<string, mixed>|null $raw
 */
class ImportError extends Model
{
    protected $table = 'import_errors';

    protected $fillable = [
        'run_id',
        'row_number',
        'column',
        'severity',
        'message',
        'raw',
    ];

    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'raw' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ImportRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ImportRun::class, 'run_id');
    }
}
