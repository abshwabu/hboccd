<x-filament-panels::page>
    @php($summary = $this->summary)

    <div class="grid grid-cols-1 gap-6 md:grid-cols-2">
        <x-filament::section heading="Vehicle Register">
            <ul class="space-y-2 text-sm">
                @forelse ($summary['vehicles'] as $vehicle)
                    <li class="flex justify-between border-b pb-1">
                        <span>{{ $vehicle->plate }} ({{ $vehicle->type }})</span>
                        <span class="font-semibold">{{ strtoupper($vehicle->status) }} · {{ $vehicle->odometer_km }} km</span>
                    </li>
                @empty
                    <li class="text-gray-500">No vehicles registered for this branch.</li>
                @endforelse
            </ul>
        </x-filament::section>

        <x-filament::section heading="Document Expiry Board (30 / 7 / 0 Days)">
            <ul class="space-y-2 text-sm">
                @forelse ($summary['expiry_alerts'] as $alert)
                    <li class="flex justify-between border-b pb-1">
                        <span>{{ $alert['plate'] }} · {{ $alert['document'] }}</span>
                        <span class="font-semibold">{{ $alert['expires_on'] }} ({{ $alert['days_remaining'] }}d)</span>
                    </li>
                @empty
                    <li class="text-gray-500">No upcoming or overdue document expiries.</li>
                @endforelse
            </ul>
        </x-filament::section>

        <x-filament::section heading="Recent Fuel Logs">
            <ul class="space-y-2 text-sm">
                @forelse ($summary['fuel_logs'] as $log)
                    <li class="flex justify-between border-b pb-1">
                        <span>{{ $log->date }} · {{ $log->station }} ({{ $log->litres }} L)</span>
                        <span class="font-semibold">ETB {{ \App\Support\Rounding::formatMoney($log->total) }}</span>
                    </li>
                @empty
                    <li class="text-gray-500">No fuel logs recorded.</li>
                @endforelse
            </ul>
        </x-filament::section>

        <x-filament::section heading="Work Orders & Incidents">
            <div class="space-y-3 text-sm">
                <div>
                    <h4 class="font-semibold">Work Orders ({{ count($summary['work_orders']) }})</h4>
                    @forelse ($summary['work_orders'] as $wo)
                        <div class="flex justify-between border-b py-1">
                            <span>{{ $wo->wo_no }} ({{ $wo->type }})</span>
                            <span>{{ $wo->status }} · ETB {{ \App\Support\Rounding::formatMoney($wo->total_cost) }}</span>
                        </div>
                    @empty
                        <p class="text-gray-500">No work orders.</p>
                    @endforelse
                </div>
                <div>
                    <h4 class="font-semibold">Incidents ({{ count($summary['incidents']) }})</h4>
                    @forelse ($summary['incidents'] as $inc)
                        <div class="flex justify-between border-b py-1">
                            <span>{{ $inc->occurred_at?->toDateString() }} · {{ $inc->type }}</span>
                            <span>ETB {{ \App\Support\Rounding::formatMoney($inc->estimated_loss) }}</span>
                        </div>
                    @empty
                        <p class="text-gray-500">No incidents recorded.</p>
                    @endforelse
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
