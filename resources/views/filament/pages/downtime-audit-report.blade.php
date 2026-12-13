<x-filament-panels::page>
    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
        <table class="min-w-full divide-y divide-gray-200 text-left text-xs dark:divide-gray-700">
            <thead class="bg-gray-50 dark:bg-gray-800">
                <tr>
                    <th class="px-4 py-2 font-semibold">Occurred At</th>
                    <th class="px-4 py-2 font-semibold">Branch</th>
                    <th class="px-4 py-2 font-semibold">User</th>
                    <th class="px-4 py-2 font-semibold">Manual No</th>
                    <th class="px-4 py-2 font-semibold">Document</th>
                    <th class="px-4 py-2 font-semibold">Late Entry Reason</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($this->lateEntries as $entry)
                    <tr>
                        <td class="px-4 py-2">{{ $entry->occurred_at->toDateTimeString() }}</td>
                        <td class="px-4 py-2">{{ $entry->branch?->code ?? 'Global' }}</td>
                        <td class="px-4 py-2">{{ $entry->user?->name ?? 'System' }}</td>
                        <td class="px-4 py-2 font-mono">{{ $entry->manual_document_no }}</td>
                        <td class="px-4 py-2 font-mono">{{ $entry->auditable_type }} #{{ $entry->auditable_id }}</td>
                        <td class="px-4 py-2">{{ $entry->late_entry_reason }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-4 text-center text-gray-500">No downtime or backdated entries recorded.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
