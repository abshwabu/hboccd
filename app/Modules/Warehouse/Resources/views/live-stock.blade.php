<x-filament-panels::page>
    <div class="space-y-4">
        <div class="flex flex-wrap gap-2">
            @foreach (['sku' => 'By SKU', 'batch' => 'By Batch', 'location' => 'By Location', 'status' => 'By Status', 'minmax' => 'Min / Max Levels'] as $key => $label)
                <x-filament::button
                    type="button"
                    wire:click="setTab('{{ $key }}')"
                    :color="$activeTab === $key ? 'primary' : 'gray'"
                    size="sm"
                >
                    {{ $label }}
                </x-filament::button>
            @endforeach
        </div>

        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 overflow-x-auto">
            @php($rows = $this->getRows())

            @if ($activeTab === 'sku')
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b"><th class="py-2 pr-4">SKU</th><th class="py-2 pr-4">Product</th><th class="py-2 pr-4">Cases + Loose</th><th class="py-2">Base Units</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b"><td class="py-2 pr-4 font-medium">{{ $row['product_code'] }}</td><td class="py-2 pr-4">{{ $row['product_name'] }}</td><td class="py-2 pr-4">{{ $row['qty_display'] }}</td><td class="py-2">{{ number_format($row['quantity_units']) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="py-4 text-center text-gray-500">No stock balances found for the active branch.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif ($activeTab === 'batch')
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b"><th class="py-2 pr-4">SKU</th><th class="py-2 pr-4">Batch</th><th class="py-2 pr-4">Expiry</th><th class="py-2 pr-4">Blocked</th><th class="py-2 pr-4">Cases + Loose</th><th class="py-2">Base Units</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b"><td class="py-2 pr-4">{{ $row['product_code'] }}</td><td class="py-2 pr-4">{{ $row['batch_code'] }}</td><td class="py-2 pr-4">{{ $row['expiry_date'] }}</td><td class="py-2 pr-4">{{ $row['is_blocked'] ? 'YES' : 'No' }}</td><td class="py-2 pr-4">{{ $row['qty_display'] }}</td><td class="py-2">{{ number_format($row['quantity_units']) }}</td></tr>
                        @empty
                            <tr><td colspan="6" class="py-4 text-center text-gray-500">No batch balances found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif ($activeTab === 'location')
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b"><th class="py-2 pr-4">Zone</th><th class="py-2 pr-4">Location</th><th class="py-2 pr-4">SKU</th><th class="py-2 pr-4">Cases + Loose</th><th class="py-2">Base Units</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b"><td class="py-2 pr-4">{{ $row['zone_code'] }}</td><td class="py-2 pr-4">{{ $row['location_code'] }}</td><td class="py-2 pr-4">{{ $row['product_code'] }}</td><td class="py-2 pr-4">{{ $row['qty_display'] }}</td><td class="py-2">{{ number_format($row['quantity_units']) }}</td></tr>
                        @empty
                            <tr><td colspan="5" class="py-4 text-center text-gray-500">No location balances found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif ($activeTab === 'status')
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b"><th class="py-2 pr-4">SKU</th><th class="py-2 pr-4">Status</th><th class="py-2 pr-4">Cases + Loose</th><th class="py-2">Base Units</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b"><td class="py-2 pr-4">{{ $row['product_code'] }}</td><td class="py-2 pr-4">{{ strtoupper($row['status']) }}</td><td class="py-2 pr-4">{{ $row['qty_display'] }}</td><td class="py-2">{{ number_format($row['quantity_units']) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="py-4 text-center text-gray-500">No status balances found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <table class="w-full text-left text-sm">
                    <thead><tr class="border-b"><th class="py-2 pr-4">SKU</th><th class="py-2 pr-4">Available</th><th class="py-2 pr-4">Min Level</th><th class="py-2 pr-4">Max Level</th><th class="py-2">Flag</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b">
                                <td class="py-2 pr-4">{{ $row['product_code'] }}</td>
                                <td class="py-2 pr-4">{{ $row['available_display'] }}</td>
                                <td class="py-2 pr-4">{{ $row['min_display'] }}</td>
                                <td class="py-2 pr-4">{{ $row['max_display'] }}</td>
                                <td class="py-2 font-semibold">{{ strtoupper($row['flag']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-4 text-center text-gray-500">No min/max branch levels configured.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</x-filament-panels::page>
