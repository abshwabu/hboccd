<x-filament-panels::page>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($this->modules as $module)
                <button
                    type="button"
                    wire:click="$set('selectedModule', '{{ $module }}')"
                    class="rounded-lg px-3 py-1.5 text-xs font-semibold uppercase tracking-wide transition {{ $selectedModule === $module ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-200' }}"
                >
                    {{ $module }}
                </button>
            @endforeach
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <table class="min-w-full divide-y divide-gray-200 text-left text-xs dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-800">
                    <tr>
                        <th class="sticky left-0 z-10 bg-gray-50 px-3 py-2 font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-200">
                            Permission
                        </th>
                        @foreach ($this->roles as $role)
                            <th class="px-2 py-2 text-center font-semibold text-gray-700 dark:text-gray-200">
                                {{ $role->name }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($this->modulePermissions as $permission)
                        <tr>
                            <td class="sticky left-0 z-10 whitespace-nowrap bg-white px-3 py-2 font-mono text-gray-800 dark:bg-gray-900 dark:text-gray-100">
                                {{ $permission }}
                            </td>
                            @foreach ($this->roles as $role)
                                @php($granted = $role->permissions->contains('name', $permission))
                                <td class="px-2 py-2 text-center">
                                    <input
                                        type="checkbox"
                                        @checked($granted)
                                        @disabled(! $this->canEditMatrix())
                                        wire:click="togglePermission({{ $role->id }}, '{{ $permission }}')"
                                        class="h-4 w-4 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                        aria-label="{{ $role->name }} — {{ $permission }}"
                                    />
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
