<?php

namespace App\Modules\Core\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Central registry for module.resource.action permissions across all modules.
 */
final class PermissionRegistry
{
    /**
     * Standard ERP permission actions.
     *
     * @var list<string>
     */
    public const array STANDARD_ACTIONS = [
        'view',
        'create',
        'edit',
        'approve',
        'post',
        'reverse',
        'export',
        'view_cost',
    ];

    /**
     * @var array<string, array<string, list<string>>>
     */
    private static array $definitions = [];

    /**
     * Register permissions for a module and its resources.
     *
     * @param  list<string>  $resources
     * @param  list<string>  $actions
     */
    public static function register(string $module, array $resources, array $actions = self::STANDARD_ACTIONS): void
    {
        $normalizedModule = Str::snake(trim($module));

        foreach ($resources as $resource) {
            $normalizedResource = Str::snake(trim($resource));
            $existing = self::$definitions[$normalizedModule][$normalizedResource] ?? [];

            foreach ($actions as $action) {
                $normalizedAction = Str::snake(trim($action));
                if (! in_array($normalizedAction, $existing, true)) {
                    $existing[] = $normalizedAction;
                }
            }

            self::$definitions[$normalizedModule][$normalizedResource] = $existing;
        }
    }

    /**
     * Return all registered permission names in module.resource.action format.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $names = [];

        foreach (self::$definitions as $module => $resources) {
            foreach ($resources as $resource => $actions) {
                foreach ($actions as $action) {
                    $names[] = "{$module}.{$resource}.{$action}";
                }
            }
        }

        return $names;
    }

    /**
     * Return registered permissions grouped by module and resource.
     *
     * @return array<string, array<string, list<string>>>
     */
    public static function grouped(): array
    {
        return self::$definitions;
    }

    /**
     * Persist all registered permissions into Spatie's permissions table idempotently.
     */
    public static function sync(string $guardName = 'web'): int
    {
        $all = self::all();
        if ($all === []) {
            return 0;
        }

        $now = now();
        $rows = array_map(
            static fn (string $permission): array => [
                'name' => $permission,
                'guard_name' => $guardName,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $all,
        );

        DB::table('permissions')->insertOrIgnore($rows);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return count($all);
    }

    public static function reset(): void
    {
        self::$definitions = [];
    }
}
