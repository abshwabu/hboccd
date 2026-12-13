<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $key
 * @property string $group
 * @property string $label
 * @property string $type
 * @property mixed $default
 * @property list<string>|null $validation_rules
 * @property bool $is_branch_scoped
 */
class SettingDefinition extends Model
{
    protected $table = 'setting_definitions';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'group',
        'label',
        'type',
        'default',
        'validation_rules',
        'is_branch_scoped',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default' => 'json',
            'validation_rules' => 'array',
            'is_branch_scoped' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Setting, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(Setting::class, 'key', 'key');
    }
}
