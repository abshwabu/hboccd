<x-filament-panels::page>
    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
        <h2 class="mb-3 text-base font-semibold">Outbound Gate Pass &amp; Departure History</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2 pr-4">Pass #</th>
                        <th class="py-2 pr-4">Vehicle</th>
                        <th class="py-2 pr-4">Driver</th>
                        <th class="py-2 pr-4">Status</th>
                        <th class="py-2 pr-4">Odometer Out</th>
                        <th class="py-2 pr-4">Odometer In</th>
                        <th class="py-2 pr-4">Released At</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($passes as $pass)
                        <tr>
                            <td class="py-2 pr-4 font-semibold">{{ $pass->pass_no }}</td>
                            <td class="py-2 pr-4">{{ $pass->vehicle_plate ?? '—' }}</td>
                            <td class="py-2 pr-4">{{ $pass->driver ?? $pass->walk_in_name ?? '—' }}</td>
                            <td class="py-2 pr-4 uppercase">{{ $pass->status }}</td>
                            <td class="py-2 pr-4">{{ $pass->odometer_out ?? '—' }}</td>
                            <td class="py-2 pr-4">{{ $pass->odometer_in ?? '—' }}</td>
                            <td class="py-2 pr-4">{{ $pass->released_at ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-4 text-center text-gray-500">No outbound gate passes recorded.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
