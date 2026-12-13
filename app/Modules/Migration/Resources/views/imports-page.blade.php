<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white mb-4">Run Excel / CSV Import</h2>

            <form wire:submit="runImport" class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Importer</label>
                    <select wire:model.live="selectedType" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm">
                        @foreach ($this->getImporterOptions() as $type => $label)
                            <option value="{{ $type }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @if ($selectedType !== '')
                        <div class="mt-2 flex gap-3 text-xs">
                            <a href="{{ route('migration.imports.template', ['type' => $selectedType, 'format' => 'xlsx']) }}" class="text-primary-600 underline">Download XLSX Template</a>
                            <a href="{{ route('migration.imports.template', ['type' => $selectedType, 'format' => 'csv']) }}" class="text-primary-600 underline">Download CSV Template</a>
                        </div>
                    @endif
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Mode</label>
                    <select wire:model="mode" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm">
                        <option value="dry_run">Dry Run (Validate &amp; Preview Only)</option>
                        <option value="commit">Commit (Upsert in Transactional Chunks)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Spreadsheet (.xlsx / .csv)</label>
                    <input type="file" wire:model="upload" accept=".xlsx,.csv" class="block w-full text-sm" />
                </div>

                <div class="md:col-span-3">
                    <x-filament::button type="submit">
                        Execute Import
                    </x-filament::button>
                </div>
            </form>
        </div>

        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <h2 class="text-base font-semibold text-gray-950 dark:text-white mb-4">Import History</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700">
                            <th class="py-2 pr-4">#</th>
                            <th class="py-2 pr-4">Type</th>
                            <th class="py-2 pr-4">Mode</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 pr-4">Rows (OK / Err)</th>
                            <th class="py-2 pr-4">Finished</th>
                            <th class="py-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->getRuns() as $run)
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <td class="py-2 pr-4">{{ $run->id }}</td>
                                <td class="py-2 pr-4">{{ $run->type }}</td>
                                <td class="py-2 pr-4">{{ $run->mode }}</td>
                                <td class="py-2 pr-4">{{ $run->status }}</td>
                                <td class="py-2 pr-4">{{ $run->total_rows }} ({{ $run->ok_rows }} / {{ $run->error_rows }})</td>
                                <td class="py-2 pr-4">{{ $run->finished_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                <td class="py-2 space-x-2">
                                    <button type="button" wire:click="selectRun({{ $run->id }})" class="text-primary-600 underline text-xs">Details</button>
                                    <a href="{{ route('migration.imports.errors', ['run' => $run->id]) }}" class="text-danger-600 underline text-xs">Errors CSV</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-4 text-center text-gray-500">No import runs yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($selectedRun = $this->getSelectedRun())
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                        Run #{{ $selectedRun->id }} Details — {{ $selectedRun->type }} ({{ $selectedRun->mode }})
                    </h2>
                    <a href="{{ route('migration.imports.errors', ['run' => $selectedRun->id]) }}" class="text-primary-600 underline text-sm">
                        Download Error CSV
                    </a>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="py-2 pr-4">Row</th>
                                <th class="py-2 pr-4">Severity</th>
                                <th class="py-2 pr-4">Column</th>
                                <th class="py-2">Message</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($selectedRun->errors as $err)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="py-2 pr-4">{{ $err->row_number }}</td>
                                    <td class="py-2 pr-4">{{ strtoupper($err->severity) }}</td>
                                    <td class="py-2 pr-4">{{ $err->column ?? '—' }}</td>
                                    <td class="py-2">{{ $err->message }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-4 text-center text-gray-500">No errors or warnings recorded.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
