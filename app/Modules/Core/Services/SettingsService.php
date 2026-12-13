<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Contracts\SettingsContract;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\SettingDefinition;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SettingsService implements SettingsContract
{
    public function __construct(private readonly BranchContextContract $branchContext) {}

    public function get(string $key, ?int $branchId = null, CarbonInterface|string|null $date = null): mixed
    {
        /** @var SettingDefinition|null $definition */
        $definition = SettingDefinition::query()->find($key);

        if ($definition === null) {
            throw new InvalidArgumentException("Setting definition [{$key}] does not exist.");
        }

        $asOf = $this->normalizeDate($date)->toDateString();
        $effectiveBranchId = $definition->is_branch_scoped
            ? ($branchId ?? $this->branchContext->currentBranchId())
            : null;

        if ($effectiveBranchId !== null) {
            $branchSetting = $this->findEffective($key, $effectiveBranchId, $asOf);
            if ($branchSetting !== null) {
                return $branchSetting->value;
            }
        }

        $globalSetting = $this->findEffective($key, null, $asOf);
        if ($globalSetting !== null) {
            return $globalSetting->value;
        }

        return $definition->default;
    }

    /**
     * @throws ValidationException
     */
    public function set(
        string $key,
        mixed $value,
        ?int $branchId = null,
        CarbonInterface|string|null $effectiveFrom = null,
        ?int $changedBy = null,
    ): void {
        $this->put($key, $value, $branchId, $effectiveFrom, $changedBy);
    }

    /**
     * @throws ValidationException
     */
    public function put(
        string $key,
        mixed $value,
        ?int $branchId = null,
        CarbonInterface|string|null $effectiveFrom = null,
        ?int $changedBy = null,
    ): Setting {
        /** @var SettingDefinition|null $definition */
        $definition = SettingDefinition::query()->find($key);

        if ($definition === null) {
            throw new InvalidArgumentException("Setting definition [{$key}] does not exist.");
        }

        if (! $definition->is_branch_scoped && $branchId !== null) {
            throw new InvalidArgumentException("Setting [{$key}] is global and cannot be overridden per branch.");
        }

        $rules = $definition->validation_rules ?? [];
        if ($rules !== []) {
            $validator = Validator::make(['value' => $value], ['value' => $rules]);
            if ($validator->fails()) {
                throw new ValidationException($validator);
            }
        }

        $fromDate = $this->normalizeDate($effectiveFrom);
        $fromString = $fromDate->toDateString();
        $closingDate = $fromDate->subDay()->toDateString();
        $actorId = $changedBy ?? (is_numeric(auth()->id()) ? (int) auth()->id() : null);

        return DB::transaction(function () use ($key, $branchId, $value, $fromString, $closingDate, $actorId): Setting {
            $existingQuery = Setting::query()
                ->where('key', $key)
                ->whereDate('effective_from', '<', $fromString)
                ->where(static function (Builder $query) use ($fromString): void {
                    $query->whereNull('effective_to')
                        ->orWhereDate('effective_to', '>=', $fromString);
                });

            if ($branchId === null) {
                $existingQuery->whereNull('branch_id');
            } else {
                $existingQuery->where('branch_id', $branchId);
            }

            $existingQuery->update(['effective_to' => $closingDate]);

            /** @var Setting $created */
            $created = Setting::query()->create([
                'key' => $key,
                'branch_id' => $branchId,
                'value' => $value,
                'effective_from' => $fromString,
                'effective_to' => null,
                'changed_by' => $actorId,
            ]);

            return $created;
        });
    }

    /**
     * @return Collection<int, Setting>
     */
    public function history(?string $key = null, ?int $branchId = null): Collection
    {
        $query = Setting::query()
            ->with(['definition', 'branch', 'changer'])
            ->orderByDesc('effective_from')
            ->orderByDesc('id');

        if ($key !== null) {
            $query->where('key', $key);
        }

        if ($branchId !== null) {
            $query->where(static function (Builder $builder) use ($branchId): void {
                $builder->whereNull('branch_id')
                    ->orWhere('branch_id', $branchId);
            });
        }

        return $query->get();
    }

    private function findEffective(string $key, ?int $branchId, string $asOf): ?Setting
    {
        $query = Setting::query()
            ->where('key', $key)
            ->whereDate('effective_from', '<=', $asOf)
            ->where(static function (Builder $builder) use ($asOf): void {
                $builder->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $asOf);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id');

        if ($branchId === null) {
            $query->whereNull('branch_id');
        } else {
            $query->where('branch_id', $branchId);
        }

        /** @var Setting|null $setting */
        $setting = $query->first();

        return $setting;
    }

    private function normalizeDate(CarbonInterface|string|null $date): CarbonImmutable
    {
        if ($date === null) {
            return CarbonImmutable::now('Africa/Addis_Ababa')->startOfDay();
        }

        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::instance($date)->startOfDay();
        }

        return CarbonImmutable::parse($date, 'Africa/Addis_Ababa')->startOfDay();
    }
}
