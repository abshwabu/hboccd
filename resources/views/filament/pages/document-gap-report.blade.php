<x-filament-panels::page>
    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
        <table class="min-w-full divide-y divide-gray-200 text-left text-xs dark:divide-gray-700">
            <thead class="bg-gray-50 dark:bg-gray-800">
                <tr>
                    <th class="px-4 py-2 font-semibold">Branch</th>
                    <th class="px-4 py-2 font-semibold">Document Type</th>
                    <th class="px-4 py-2 font-semibold">Prefix</th>
                    <th class="px-4 py-2 font-semibold">Issued Max</th>
                    <th class="px-4 py-2 font-semibold">Status</th>
                    <th class="px-4 py-2 font-semibold">Missing Numbers</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                @forelse ($this->reportRows as $row)
                    <tr>
                        <td class="px-4 py-2 font-semibold">{{ $row['branch_code'] }}</td>
                        <td class="px-4 py-2 font-mono">{{ $row['type'] }}</td>
                        <td class="px-4 py-2 font-mono">{{ $row['prefix'] }}</td>
                        <td class="px-4 py-2">{{ $row['expected_max'] }}</td>
                        <td class="px-4 py-2">
                            @if ($row['missing_count'] === 0)
                                <span class="rounded bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">OK</span>
                            @else
                                <span class="rounded bg-red-100 px-2 py-0.5 text-[11px] font-semibold text-red-800">
                                    {{ $row['missing_count'] }} Gap(s)
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-2 font-mono text-red-700 dark:text-red-300">
                            {{ $row['missing_count'] > 0 ? implode(', ', $row['missing_numbers']) : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-4 text-center text-gray-500">No document sequences configured.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
