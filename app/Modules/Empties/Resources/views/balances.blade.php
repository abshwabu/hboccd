<x-filament-panels::page>
    <div class="space-y-6">
        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Depot Empties Stock (Bottles, Crates &amp; Pallets)</h2>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-2">Code</th>
                            <th class="py-2">Item</th>
                            <th class="py-2">Type</th>
                            <th class="py-2">Condition</th>
                            <th class="py-2 text-right">Qty</th>
                            <th class="py-2 text-right">Deposit (ETB)</th>
                            <th class="py-2 text-right">Value (ETB)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($depotStock as $row)
                            <tr>
                                <td class="py-2 font-mono text-xs">{{ $row['code'] }}</td>
                                <td class="py-2">{{ $row['name'] }}</td>
                                <td class="py-2 uppercase">{{ $row['type'] }}</td>
                                <td class="py-2">{{ $row['condition'] }}</td>
                                <td class="py-2 text-right font-semibold">{{ $row['qty'] }}</td>
                                <td class="py-2 text-right">{{ $row['current_deposit_etb'] }}</td>
                                <td class="py-2 text-right font-semibold">{{ $row['value_etb'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-4 text-center text-gray-500">No depot empties stock recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Customer Empties Balances</h2>
            <div class="mt-3 space-y-3">
                @forelse ($customerBalances as $entry)
                    <div class="rounded-lg border border-gray-100 p-3">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-gray-900">{{ $entry['name'] }}</span>
                            <span class="font-bold text-gray-900">{{ $entry['balance']->totalValueEtb }} ETB</span>
                        </div>
                        <div class="mt-1 text-xs text-gray-600">
                            Cases:
                            @foreach ($entry['balance']->cases as $c)
                                {{ $c['empty_case_code'] }}: {{ $c['complete_cases'] }} cases
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No customer empties balances.</p>
                @endforelse
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Bottler Empties Balances</h2>
            <div class="mt-3 space-y-3">
                @forelse ($bottlerBalances as $entry)
                    <div class="rounded-lg border border-gray-100 p-3">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-gray-900">{{ $entry['name'] }}</span>
                            <span class="font-bold text-gray-900">{{ $entry['balance']->totalValueEtb }} ETB</span>
                        </div>
                        <div class="mt-1 text-xs text-gray-600">
                            Cases:
                            @foreach ($entry['balance']->cases as $c)
                                {{ $c['empty_case_code'] }}: {{ $c['complete_cases'] }} cases
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No bottler empties balances.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-filament-panels::page>
