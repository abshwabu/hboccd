<?php

namespace App\Modules\Migration\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Migration\Contracts\ImportRegistryContract;
use App\Modules\Migration\Contracts\ImportRunnerContract;
use App\Modules\Migration\Models\ImportRun;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class ImportsPage extends Page
{
    use WithFileUploads;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $navigationLabel = 'Imports';

    protected static ?string $title = 'Imports';

    protected static ?string $slug = 'imports';

    protected static ?int $navigationSort = 70;

    protected static string $view = 'migration::imports-page';

    public string $selectedType = '';

    public string $mode = ImportRun::MODE_DRY_RUN;

    public mixed $upload = null;

    public ?int $selectedRunId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'migration.imports.view');
    }

    public function mount(): void
    {
        $all = app(ImportRegistryContract::class)->all();
        $first = array_key_first($all);
        if (is_string($first)) {
            $this->selectedType = $first;
        }
    }

    /**
     * @return array<string, string>
     */
    public function getImporterOptions(): array
    {
        $options = [];
        foreach (app(ImportRegistryContract::class)->all() as $type => $definition) {
            $options[$type] = $definition->label()." ({$type})";
        }

        return $options;
    }

    /**
     * @return Collection<int, ImportRun>
     */
    public function getRuns(): Collection
    {
        return ImportRun::query()
            ->with('starter')
            ->orderByDesc('id')
            ->limit(25)
            ->get();
    }

    public function getSelectedRun(): ?ImportRun
    {
        if ($this->selectedRunId === null) {
            return null;
        }

        return ImportRun::query()->with('errors')->find($this->selectedRunId);
    }

    public function selectRun(int $runId): void
    {
        $this->selectedRunId = $runId;
    }

    public function runImport(): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }

        $permission = $this->mode === ImportRun::MODE_COMMIT ? 'migration.imports.post' : 'migration.imports.create';
        if (! app(AccessServiceContract::class)->can($user, $permission)) {
            Notification::make()->title('Permission denied')->danger()->send();

            return;
        }

        if ($this->selectedType === '' || ! $this->upload instanceof TemporaryUploadedFile) {
            Notification::make()->title('Select an importer and upload a CSV or XLSX file')->warning()->send();

            return;
        }

        $storedRelative = $this->upload->store('imports', 'local');
        if (! is_string($storedRelative)) {
            Notification::make()->title('Failed to store uploaded file')->danger()->send();

            return;
        }

        $fullPath = Storage::disk('local')->path($storedRelative);
        $runner = app(ImportRunnerContract::class);

        $run = $this->mode === ImportRun::MODE_COMMIT
            ? $runner->commit($this->selectedType, $fullPath, $user)
            : $runner->dryRun($this->selectedType, $fullPath, $user);

        $this->selectedRunId = $run->id;
        $this->upload = null;

        Notification::make()
            ->title("Import run #{$run->id} ({$run->mode}) finished: {$run->status}")
            ->success()
            ->send();
    }
}
