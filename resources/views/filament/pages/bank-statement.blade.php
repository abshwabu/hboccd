<x-filament-panels::page>
    @php($data = $this->statementData)
    @php($banks = $this->bankOptions())

    <div class="space-y-6">
        <x-filament::section heading="Filter by Bank &amp; Date">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3 text-sm">
                <div>
                    <label for="filter-bank" class="block font-medium">Bank</label>
                    <select id="filter-bank" wire:model.live="filterBankAccountId" class="mt-1 w-full rounded border-gray-300 p-2 dark:border-gray-700 dark:bg-gray-800">
                        <option value="">All Banks</option>
                        @foreach ($banks as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="filter-from" class="block font-medium">Date From</label>
                    <input id="filter-from" type="date" wire:model.live="filterDateFrom" class="mt-1 w-full rounded border-gray-300 p-2 dark:border-gray-700 dark:bg-gray-800" />
                </div>
                <div>
                    <label for="filter-to" class="block font-medium">Date To</label>
                    <input id="filter-to" type="date" wire:model.live="filterDateTo" class="mt-1 w-full rounded border-gray-300 p-2 dark:border-gray-700 dark:bg-gray-800" />
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Bank Statement Transactions">
            <div class="overflow-x-auto text-sm">
                <table class="w-full border-collapse text-left">
                    <thead>
                        <tr class="border-b bg-gray-50 text-xs uppercase text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                            <th class="p-2">Date</th>
                            <th class="p-2">Bank</th>
                            <th class="p-2">Sender's Name</th>
                            <th class="p-2">Reference</th>
                            <th class="p-2">Description</th>
                            <th class="p-2 text-right">Credit (ETB)</th>
                            <th class="p-2 text-right">Debit (ETB)</th>
                            <th class="p-2">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($data['rows'] as $row)
                            <tr>
                                <td class="p-2 whitespace-nowrap">{{ $row['date'] }}</td>
                                <td class="p-2">{{ $row['bank'] }}</td>
                                <td class="p-2">{{ $row['sender_name'] }}</td>
                                <td class="p-2 font-medium">{{ $row['reference'] }}</td>
                                <td class="p-2">{{ $row['description'] }}</td>
                                <td class="p-2 text-right tabular-nums">{{ $row['credit'] }}</td>
                                <td class="p-2 text-right tabular-nums">{{ $row['debit'] }}</td>
                                <td class="p-2 uppercase text-xs">{{ $row['status'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="p-4 text-center text-gray-500">No bank transactions match the selected filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 bg-gray-100 font-bold dark:bg-gray-800">
                            <td colspan="5" class="p-2 text-right">TOTAL</td>
                            <td class="p-2 text-right tabular-nums">{{ $data['total_credit'] }}</td>
                            <td class="p-2 text-right tabular-nums">{{ $data['total_debit'] }}</td>
                            <td class="p-2 text-right tabular-nums">Net: {{ $data['net'] }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
