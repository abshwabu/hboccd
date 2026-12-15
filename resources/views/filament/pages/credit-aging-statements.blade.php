<x-filament-panels::page>
    <div class="space-y-6">
        @if ($this->agingData)
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
                <h2 class="text-base font-bold text-gray-900">Receivables Aging (As Of {{ $this->agingData['as_of'] }})</h2>
                <table class="min-w-full text-left text-xs">
                    <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                        <tr>
                            <th class="px-3 py-2">Customer</th>
                            <th class="px-3 py-2">Current</th>
                            <th class="px-3 py-2">1-30</th>
                            <th class="px-3 py-2">31-60</th>
                            <th class="px-3 py-2">61-90</th>
                            <th class="px-3 py-2">Over 90</th>
                            <th class="px-3 py-2">Total (ETB)</th>
                            <th class="px-3 py-2">Statement</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($this->agingData['customers'] as $row)
                            <tr>
                                <td class="px-3 py-2 font-medium">{{ $row['name'] }} ({{ $row['code'] }})</td>
                                <td class="px-3 py-2">{{ $row['current'] }}</td>
                                <td class="px-3 py-2">{{ $row['d1_30'] }}</td>
                                <td class="px-3 py-2">{{ $row['d31_60'] }}</td>
                                <td class="px-3 py-2">{{ $row['d61_90'] }}</td>
                                <td class="px-3 py-2 text-red-700 font-semibold">{{ $row['over_90'] }}</td>
                                <td class="px-3 py-2 font-bold">{{ $row['total'] }}</td>
                                <td class="px-3 py-2">
                                    <x-filament::button size="xs" wire:click="$set('statementCustomerId', {{ $row['customer_id'] }})">
                                        View Statement
                                    </x-filament::button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-3 py-4 text-center text-gray-500">No open receivables.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @if ($this->statementData)
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-2 text-xs">
                <h2 class="text-base font-bold text-gray-900">
                    Statement: {{ $this->statementData['customer']['name'] }} ({{ $this->statementData['from_date'] }} to {{ $this->statementData['to_date'] }})
                </h2>
                <p>Outstanding Money: <strong>{{ $this->statementData['total_outstanding_etb'] }} ETB</strong></p>
                <p>
                    Empties Balance: <strong>{{ $this->statementData['empties_balance']['total_cases'] }} cases</strong>
                    ({{ $this->statementData['empties_balance']['total_value_etb'] }} ETB)
                </p>
            </div>
        @endif
    </div>
</x-filament-panels::page>
