<?php

namespace App\Modules\Core\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\SettingDefinition;
use App\Modules\Core\Services\Settings;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class SettingsPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Effective-Dated Settings';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'settings';

    protected static string $view = 'filament.pages.settings';

    public string $selectedGroup = 'tax';

    /** @var array<string, string> */
    public array $draftValues = [];

    /** @var array<string, string> */
    public array $draftEffectiveFrom = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return app(AccessServiceContract::class)->can($user, 'core.settings.view');
    }

    public function mount(): void
    {
        $this->hydrateDrafts();
    }

    public function updatedSelectedGroup(): void
    {
        $this->hydrateDrafts();
    }

    /**
     * @return list<string>
     */
    public function getGroupsProperty(): array
    {
        /** @var list<string> $groups */
        $groups = SettingDefinition::query()
            ->select('group')
            ->distinct()
            ->orderBy('group')
            ->pluck('group')
            ->all();

        return $groups;
    }

    /**
     * @return Collection<int, SettingDefinition>
     */
    public function getDefinitionsProperty(): Collection
    {
        return SettingDefinition::query()
            ->where('group', $this->selectedGroup)
            ->orderBy('key')
            ->get();
    }

    /**
     * @return Collection<int, Setting>
     */
    public function getHistoryProperty(): Collection
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        return Settings::history(branchId: $branchId)->take(50);
    }

    public function canEditSettings(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'core.settings.edit');
    }

    public function saveSetting(string $key): void
    {
        if (! $this->canEditSettings()) {
            abort(403, 'You are not authorized to edit settings.');
        }

        /** @var SettingDefinition $definition */
        $definition = SettingDefinition::query()->findOrFail($key);
        $raw = $this->draftValues[$key] ?? '';
        $value = $this->castInputValue($definition->type, $raw);
        $effectiveFrom = $this->draftEffectiveFrom[$key] ?? CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();
        $branchId = $definition->is_branch_scoped
            ? app(BranchContextContract::class)->currentBranchId()
            : null;

        Settings::set($key, $value, $branchId, $effectiveFrom);

        Notification::make()
            ->title("Saved {$definition->label} effective {$effectiveFrom}")
            ->success()
            ->send();
    }

    private function hydrateDrafts(): void
    {
        $today = CarbonImmutable::now('Africa/Addis_Ababa')->toDateString();

        foreach ($this->getDefinitionsProperty() as $definition) {
            $current = Settings::get($definition->key);
            $this->draftValues[$definition->key] = is_array($current)
                ? (string) json_encode($current)
                : (is_bool($current) ? ($current ? 'true' : 'false') : (string) ($current ?? ''));
            $this->draftEffectiveFrom[$definition->key] = $today;
        }
    }

    private function castInputValue(string $type, string $raw): mixed
    {
        $trimmed = trim($raw);

        if ($trimmed === '') {
            return null;
        }

        return match ($type) {
            'integer' => (int) $trimmed,
            'boolean' => in_array(strtolower($trimmed), ['1', 'true', 'yes', 'on'], true),
            'array', 'json' => json_decode($trimmed, true, 512, JSON_THROW_ON_ERROR),
            default => $trimmed,
        };
    }
}
