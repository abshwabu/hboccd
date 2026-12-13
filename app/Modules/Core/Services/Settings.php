<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Static facade-style entrypoint for effective-dated settings (`Settings::get(key, branchId, date)`).
 */
final class Settings
{
    public static function get(string $key, ?int $branchId = null, CarbonInterface|string|null $date = null): mixed
    {
        return app(SettingsService::class)->get($key, $branchId, $date);
    }

    public static function set(
        string $key,
        mixed $value,
        ?int $branchId = null,
        CarbonInterface|string|null $effectiveFrom = null,
        ?int $changedBy = null,
    ): Setting {
        return app(SettingsService::class)->put($key, $value, $branchId, $effectiveFrom, $changedBy);
    }

    /**
     * @return Collection<int, Setting>
     */
    public static function history(?string $key = null, ?int $branchId = null): Collection
    {
        return app(SettingsService::class)->history($key, $branchId);
    }
}
