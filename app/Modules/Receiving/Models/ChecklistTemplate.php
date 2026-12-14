<?php

namespace App\Modules\Receiving\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property list<array{key: string, label: string, mandatory: bool}> $items
 * @property bool $is_active
 */
class ChecklistTemplate extends Model
{
    use Auditable;

    public const string CODE_GATE_PRE_OFFLOAD = 'gate_pre_offload';

    public const string CODE_PRE_GRN_SIGN = 'pre_grn_sign';

    protected $table = 'checklist_templates';

    protected $fillable = [
        'code',
        'name',
        'description',
        'items',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ChecklistRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(ChecklistRun::class, 'template_id');
    }

    /**
     * @return list<array{key: string, label: string, mandatory: bool}>
     */
    public function mandatoryItems(): array
    {
        return array_values(array_filter(
            $this->items,
            static fn (array $item): bool => $item['mandatory'],
        ));
    }
}
