<x-filament-panels::page>
    @php($d = $this->dashboard)

    <div class="space-y-6">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-4 text-sm">
            <x-filament::section heading="Cash Position">
                <div>Cashbooks: ETB {{ $d['cash_position']['cash_etb'] }}</div>
                <div>Banks: ETB {{ $d['cash_position']['bank_etb'] }}</div>
                <div class="font-bold">Total: ETB {{ $d['cash_position']['total_etb'] }}</div>
            </x-filament::section>

            <x-filament::section heading="Stock Value">
                <div class="text-lg font-bold">ETB {{ $d['stock_value_etb'] }}</div>
            </x-filament::section>

            <x-filament::section heading="Receivables">
                <div>Total: ETB {{ $d['receivables']['total_etb'] }}</div>
                <div class="text-red-600 font-semibold">Overdue: ETB {{ $d['receivables']['overdue_etb'] }}</div>
            </x-filament::section>

            <x-filament::section heading="Approvals, Claims & Exceptions">
                <div>Open Claims: {{ $d['open_claims']['count'] }} (ETB {{ $d['open_claims']['total_etb'] }})</div>
                <div>Pending Approvals: {{ $d['pending_approvals_and_exceptions']['pending_approvals'] }}</div>
                <div>Open Deviations: {{ $d['pending_approvals_and_exceptions']['open_deviations'] }}</div>
            </x-filament::section>
        </div>

        <x-filament::section heading="Sales by Branch & Channel ({{ $d['date_from'] }} to {{ $d['date_to'] }} vs Previous)">
            <div class="space-y-1 text-sm">
                @forelse ($d['sales_by_branch_and_channel'] as $row)
                    <div class="flex justify-between border-b py-1">
                        <span>{{ $row['branch_code'] }} · {{ strtoupper($row['channel']) }}</span>
                        <span>Current: ETB {{ $row['current_etb'] }} | Prev: ETB {{ $row['previous_etb'] }} | Δ ETB {{ $row['delta_etb'] }}</span>
                    </div>
                @empty
                    <p class="text-gray-500">No posted sales in the selected periods.</p>
                @endforelse
            </div>
        </x-filament::section>

        <x-filament::section heading="Empties Exposure">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 text-sm">
                <div>Customers: {{ $d['empties_exposure']['customer_cases'] }} cases (ETB {{ $d['empties_exposure']['customer_etb'] }})</div>
                <div>Bottler: {{ $d['empties_exposure']['bottler_cases'] }} cases (ETB {{ $d['empties_exposure']['bottler_etb'] }})</div>
            </div>
        </x-filament::section>

        <x-filament::section heading="KPI Scorecards (from kpi_snapshots)">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-5 text-sm">
                @foreach ($d['kpi_tiles'] as $tile)
                    <div class="rounded border p-3">
                        <div class="font-semibold">{{ $tile['label'] }}</div>
                        <div class="text-lg font-bold">{{ $tile['actual'] }}{{ $tile['unit'] }}</div>
                        <div class="text-xs text-gray-500">Target: {{ $tile['target'] }}{{ $tile['unit'] }} ({{ strtoupper($tile['status']) }})</div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
