<x-filament-panels::page>
    @php($report = $this->report)

    <div class="space-y-6">
        <x-filament::section heading="Channel Economics ({{ $report['period'] }})">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3 text-sm">
                @forelse ($report['channels'] as $channel => $metrics)
                    <div class="rounded border p-3">
                        <div class="font-bold uppercase">{{ $channel }}</div>
                        <div>Total Vehicle Cost: ETB {{ $metrics['vehicle_cost'] }}</div>
                        <div>Cases Delivered: {{ $metrics['cases_delivered'] }}</div>
                        <div>Cost / Case: ETB {{ $metrics['cost_per_case'] }}</div>
                    </div>
                @empty
                    <div class="text-gray-500">Select a branch to view channel cost economics.</div>
                @endforelse
            </div>
        </x-filament::section>

        <x-filament::section heading="Monthly Vehicle Cost & Fuel Efficiency">
            <div class="space-y-2 text-sm">
                @forelse ($report['vehicles'] as $row)
                    <div class="flex flex-wrap justify-between border-b py-2">
                        <span class="font-semibold">{{ $row['plate'] }}</span>
                        <span>{{ $row['distance_km'] }} km · {{ $row['litres'] }} L ({{ $row['litres_per_100km'] }} L/100km)</span>
                        <span>Total: ETB {{ $row['total_cost'] }} · Cost/Case: ETB {{ $row['cost_per_case'] }}</span>
                    </div>
                @empty
                    <div class="text-gray-500">No vehicle cost rows for {{ $report['period'] }}.</div>
                @endforelse
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
