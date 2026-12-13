<x-filament-panels::page>
    <div class="space-y-6">
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($this->groups as $group)
                <button
                    type="button"
                    wire:click="$set('selectedGroup', '{{ $group }}')"
                    class="rounded-lg px-3 py-1.5 text-xs font-semibold uppercase tracking-wide transition {{ $selectedGroup === $group ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-200' }}"
                >
                    {{ $group }}
                </button>
            @endforeach
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <table class="min-w-full divide-y divide-gray-200 text-left text-xs dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-800">
                    <tr>
                        <th class="px-4 py-2 font-semibold">Setting</th>
                        <th class="px-4 py-2 font-semibold">Scope</th>
                        <th class="px-4 py-2 font-semibold">Value</th>
                        <th class="px-4 py-2 font-semibold">Effective From</th>
                        <th class="px-4 py-2 font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($this->definitions as $definition)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-gray-900 dark:text-gray-100">{{ $definition->label }}</div>
                                <div class="font-mono text-[11px] text-gray-500">{{ $definition->key }} ({{ $definition->type }})</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="rounded bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                    {{ $definition->is_branch_scoped ? 'Branch' : 'Global' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <input
                                    type="text"
                                    wire:model.defer="draftValues.{{ $definition->key }}"
                                    @disabled(! $this->canEditSettings())
                                    class="w-44 rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950"
                                />
                            </td>
                            <td class="px-4 py-3">
                                <input
                                    type="date"
                                    wire:model.defer="draftEffectiveFrom.{{ $definition->key }}"
                                    @disabled(! $this->canEditSettings())
                                    class="rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs dark:border-gray-700 dark:bg-gray-950"
                                />
                            </td>
                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    wire:click="saveSetting('{{ $definition->key }}')"
                                    @disabled(! $this->canEditSettings())
                                    class="rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-700 disabled:opacity-50"
                                >
                                    Save
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="space-y-2">
            <h2 class="text-sm font-semibold text-gray-800 dark:text-gray-100">Change History</h2>
            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <table class="min-w-full divide-y divide-gray-200 text-left text-xs dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th class="px-4 py-2 font-semibold">Key</th>
                            <th class="px-4 py-2 font-semibold">Branch</th>
                            <th class="px-4 py-2 font-semibold">Value</th>
                            <th class="px-4 py-2 font-semibold">Effective From</th>
                            <th class="px-4 py-2 font-semibold">Effective To</th>
                            <th class="px-4 py-2 font-semibold">Changed By</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($this->history as $row)
                            <tr>
                                <td class="px-4 py-2 font-mono">{{ $row->key }}</td>
                                <td class="px-4 py-2">{{ $row->branch?->code ?? 'Global' }}</td>
                                <td class="px-4 py-2 font-mono">{{ is_array($row->value) ? json_encode($row->value) : var_export($row->value, true) }}</td>
                                <td class="px-4 py-2">{{ $row->effective_from->toDateString() }}</td>
                                <td class="px-4 py-2">{{ $row->effective_to?->toDateString() ?? 'Open' }}</td>
                                <td class="px-4 py-2">{{ $row->changer?->name ?? 'System' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-4 text-center text-gray-500">No setting overrides recorded yet (defaults active).</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
