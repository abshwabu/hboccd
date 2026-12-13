<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $branch_id
 * @property string $type
 * @property string $prefix
 * @property int $next_number
 * @property int $padding
 */
class DocumentSequence extends Model
{
    protected $table = 'document_sequences';

    protected $fillable = [
        'branch_id',
        'type',
        'prefix',
        'next_number',
        'padding',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_id' => 'integer',
            'next_number' => 'integer',
            'padding' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function formatNumber(string $branchCode, int $sequenceNumber): string
    {
        $padded = str_pad((string) $sequenceNumber, $this->padding, '0', STR_PAD_LEFT);

        return "{$branchCode}-{$this->prefix}-{$padded}";
    }
}
