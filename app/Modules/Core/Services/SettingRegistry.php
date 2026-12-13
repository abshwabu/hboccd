<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\SettingDefinition;

/**
 * Central registry allowing any module to declare its effective-dated setting definitions.
 */
final class SettingRegistry
{
    /**
     * @var array<string, array{
     *     key: string,
     *     group: string,
     *     label: string,
     *     type: string,
     *     default: mixed,
     *     validation_rules: list<string>,
     *     is_branch_scoped: bool,
     * }>
     */
    private static array $definitions = [];

    /**
     * @param  array{
     *     key: string,
     *     group: string,
     *     label: string,
     *     type: string,
     *     default?: mixed,
     *     validation_rules?: list<string>,
     *     is_branch_scoped?: bool,
     * }  $definition
     */
    public static function register(array $definition): void
    {
        self::$definitions[$definition['key']] = [
            'key' => $definition['key'],
            'group' => $definition['group'],
            'label' => $definition['label'],
            'type' => $definition['type'],
            'default' => $definition['default'] ?? null,
            'validation_rules' => $definition['validation_rules'] ?? [],
            'is_branch_scoped' => $definition['is_branch_scoped'] ?? true,
        ];
    }

    /**
     * @param  list<array{
     *     key: string,
     *     group: string,
     *     label: string,
     *     type: string,
     *     default?: mixed,
     *     validation_rules?: list<string>,
     *     is_branch_scoped?: bool,
     * }>  $definitions
     */
    public static function registerMany(array $definitions): void
    {
        foreach ($definitions as $definition) {
            self::register($definition);
        }
    }

    /**
     * @return array<string, array{
     *     key: string,
     *     group: string,
     *     label: string,
     *     type: string,
     *     default: mixed,
     *     validation_rules: list<string>,
     *     is_branch_scoped: bool,
     * }>
     */
    public static function all(): array
    {
        return self::$definitions;
    }

    public static function sync(): int
    {
        $count = 0;

        foreach (self::$definitions as $definition) {
            SettingDefinition::query()->updateOrCreate(
                ['key' => $definition['key']],
                [
                    'group' => $definition['group'],
                    'label' => $definition['label'],
                    'type' => $definition['type'],
                    'default' => $definition['default'],
                    'validation_rules' => $definition['validation_rules'],
                    'is_branch_scoped' => $definition['is_branch_scoped'],
                ],
            );
            $count++;
        }

        return $count;
    }

    public static function reset(): void
    {
        self::$definitions = [];
    }
}
