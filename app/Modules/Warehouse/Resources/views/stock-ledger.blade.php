<x-filament-panels::page>
    <div class="space-y-4">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-3 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <input type="text" wire:model.live.debounce.300ms="productCodeFilter" placeholder="Filter by SKU code..." class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm" />
            <input type="text" wire:model.live.debounce.300ms="documentNoFilter" placeholder="Filter by Document No..." class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm" />
            <select wire:model.live="statusFilter" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm">
                <option value="">All Statuses</option>
                @foreach ($this->statuses() as $status)
                    <option value="{{ $status }}">{{ strtoupper($status) }}</option>
                @endforeach
            </select>
        </div>

        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b">
                        <th class="py-2 pr-3">Posted At</th>
                        <th class="py-2 pr-3">Document</th>
                        <th class="py-2 pr-3">SKU</th>
                        <th class="py-2 pr-3">Batch</th>
                        <th class="py-2 pr-3">Location</th>
                        <th class="py-2 pr-3">Status</th>
                        <th class="py-2 pr-3">Delta (Cases + Loose)</th>
                        <th class="py-2">Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->getEntries() as $entry)
                        <tr class="border-b">
                            <td class="py-2 pr-3">{{ $entry['posted_at'] }}</td>
                            <td class="py-2 pr-3">{{ $entry['document_no'] }}</td>
                            <td class="py-2 pr-3 font-medium">{{ $entry['product_code'] }}</td>
                            <td class="py-2 pr-3">{{ $entry['batch_code'] }}</td>
                            <td class="py-2 pr-3">{{ $entry['location_code'] }}</td>
                            <td class="py-2 pr-3">{{ strtoupper($entry['status']) }}</td>
                            <td class="py-2 pr-3">{{ $entry['qty_display'] }} ({{ $entry['qty_delta_units'] }})</td>
                            <td class="py-2">{{ $entry['reason'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-4 text-center text-gray-500">No ledger entries found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
