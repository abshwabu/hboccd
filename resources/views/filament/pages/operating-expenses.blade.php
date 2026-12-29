<x-filament-panels::page>
    @php($data = $this->expensesData)

    <div class="space-y-6">
        <x-filament::section heading="Filter Expenses">
            <div class="max-w-xs text-sm">
                <label for="filter-category" class="block font-medium">Category</label>
                <select id="filter-category" wire:model.live="filterCategory" class="mt-1 w-full rounded border-gray-300 p-2 dark:border-gray-700 dark:bg-gray-800">
                    <option value="">All Categories</option>
                    @foreach (\App\Modules\Finance\Filament\Pages\OperatingExpensesPage::CATEGORIES as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </x-filament::section>

        <x-filament::section heading="Recorded Expenses">
            <div class="overflow-x-auto text-sm">
                <table class="w-full border-collapse text-left">
                    <thead>
                        <tr class="border-b bg-gray-50 text-xs uppercase text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <th class="p-2">Expense #</th>
                            <th class="p-2">Category</th>
                            <th class="p-2">Method</th>
                            <th class="p-2">Description</th>
                            <th class="p-2 text-center">Receipt</th>
                            <th class="p-2 text-right">Amount (ETB)</th>
                            <th class="p-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($data['rows'] as $row)
                            <tr>
                                <td class="p-2 font-semibold whitespace-nowrap">{{ $row['expense_no'] }}</td>
                                <td class="p-2">{{ $row['category'] }}</td>
                                <td class="p-2">{{ $row['payment_method'] }}</td>
                                <td class="p-2">{{ $row['description'] }}</td>
                                <td class="p-2 text-center">{{ $row['has_receipt'] ? 'Yes' : '—' }}</td>
                                <td class="p-2 text-right tabular-nums">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                                <td class="p-2 uppercase text-xs">{{ $row['status'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="p-4 text-center text-gray-500">No expenses recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 bg-gray-100 font-bold dark:bg-gray-800">
                            <td colspan="5" class="p-2 text-right">TOTAL</td>
                            <td class="p-2 text-right tabular-nums">{{ \App\Support\Rounding::formatMoney($data['total_etb']) }}</td>
                            <td class="p-2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
