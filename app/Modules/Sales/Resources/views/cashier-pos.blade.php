<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <label for="barcode-search" class="block text-sm font-medium text-gray-700 dark:text-gray-200">
                Fast Lookup (Scan Barcode / Invoice # / FS # / Walk-in ID)
            </label>
            <input
                id="barcode-search"
                type="text"
                wire:model.live.debounce.250ms="barcodeQuery"
                autofocus
                placeholder="Scan or type INV-..., FS-..., or ID number..."
                class="mt-1 w-full rounded-lg border-gray-300 text-base shadow-sm focus:border-primary-500 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-800"
            />
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <h2 class="mb-3 text-base font-semibold">Products Available</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-2 pr-4">SKU</th>
                            <th class="py-2 pr-4">Product</th>
                            <th class="py-2 pr-4">Pack</th>
                            <th class="py-2 pr-4">Units / Case</th>
                            <th class="py-2 pr-4">Returnable</th>
                            <th class="py-2 pr-4">Available Stock</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($products as $product)
                            <tr>
                                <td class="py-2 pr-4 font-semibold">{{ $product['code'] }}</td>
                                <td class="py-2 pr-4">{{ $product['name'] }}</td>
                                <td class="py-2 pr-4">{{ $product['pack_size'] }}</td>
                                <td class="py-2 pr-4">{{ $product['units_per_case'] }}</td>
                                <td class="py-2 pr-4">{{ $product['is_returnable'] ? 'Yes' : 'No' }}</td>
                                <td class="py-2 pr-4 font-semibold">
                                    {{ $product['available_cases'] }} cs @if ($product['available_loose'] > 0) + {{ $product['available_loose'] }} u @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-4 text-center text-gray-500">No products found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <h2 class="mb-3 text-base font-semibold">Recent Depot Invoices</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-2 pr-4">Invoice #</th>
                            <th class="py-2 pr-4">FS #</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 pr-4">Full Goods</th>
                            <th class="py-2 pr-4">Deposit</th>
                            <th class="py-2 pr-4">Empties Credit</th>
                            <th class="py-2 pr-4">Net Due</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($invoices as $inv)
                            <tr>
                                <td class="py-2 pr-4 font-semibold">{{ $inv->invoice_no }}</td>
                                <td class="py-2 pr-4">{{ $inv->fs_number ?? '—' }}</td>
                                <td class="py-2 pr-4 uppercase">{{ $inv->status }}</td>
                                <td class="py-2 pr-4">{{ $inv->goods_incl_vat }} ETB</td>
                                <td class="py-2 pr-4">{{ $inv->deposit_total }} ETB</td>
                                <td class="py-2 pr-4">{{ $inv->empties_credit_total }} ETB</td>
                                <td class="py-2 pr-4 font-bold">{{ $inv->net_due }} ETB</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-4 text-center text-gray-500">No invoices found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <h2 class="mb-3 text-base font-semibold">Paid-But-Uncollected Orders (Still Reserved)</h2>
            @if (count($uncollected) === 0)
                <p class="text-sm text-gray-500">No uncollected paid orders.</p>
            @else
                <ul class="space-y-1 text-sm">
                    @foreach ($uncollected as $order)
                        <li>
                            <span class="font-semibold">{{ $order->order_no }}</span>
                            — Paid {{ $order->paid_at?->diffForHumans() ?? 'recently' }} ({{ $order->goods_incl_vat }} ETB)
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</x-filament-panels::page>
