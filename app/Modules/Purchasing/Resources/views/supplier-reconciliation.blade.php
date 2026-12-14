<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3 rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div>
                <label class="block text-sm font-medium mb-1">Supplier</label>
                <select wire:model.live="supplierId" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm">
                    @foreach ($this->supplierOptions() as $id => $name)
                        <option value="{{ $id }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Month (YYYY-MM)</label>
                <input type="month" wire:model.live="yearMonth" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm" />
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Statement Opening (ETB)</label>
                <input type="text" wire:model.live.debounce.300ms="statementOpening" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm" />
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Statement Invoices (ETB)</label>
                <input type="text" wire:model.live.debounce.300ms="statementInvoices" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm" />
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Statement Credit Notes (ETB)</label>
                <input type="text" wire:model.live.debounce.300ms="statementCredits" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm" />
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Statement Payments + WHT (ETB)</label>
                <input type="text" wire:model.live.debounce.300ms="statementPayments" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm" />
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Statement Closing (ETB)</label>
                <input type="text" wire:model.live.debounce.300ms="statementClosing" class="w-full rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm" />
            </div>
        </div>

        @if ($recon = $this->getReconciliation())
            <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 overflow-x-auto">
                <h2 class="text-base font-semibold mb-4">Reconciliation Summary — {{ $recon['year_month'] }}</h2>
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b">
                            <th class="py-2 pr-4">Line</th>
                            <th class="py-2 pr-4">Supplier Ledger (ETB)</th>
                            <th class="py-2 pr-4">Bottler Statement (ETB)</th>
                            <th class="py-2">Variance (ETB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="border-b"><td class="py-2 pr-4">Opening Balance</td><td class="py-2 pr-4">{{ $recon['ledger']['opening'] }}</td><td class="py-2 pr-4">{{ $recon['statement']['opening'] }}</td><td class="py-2">{{ $recon['differences']['opening'] }}</td></tr>
                        <tr class="border-b"><td class="py-2 pr-4">Invoices (Gross G)</td><td class="py-2 pr-4">{{ $recon['ledger']['invoices'] }}</td><td class="py-2 pr-4">{{ $recon['statement']['invoices'] }}</td><td class="py-2">{{ $recon['differences']['invoices'] }}</td></tr>
                        <tr class="border-b"><td class="py-2 pr-4">Credit Notes</td><td class="py-2 pr-4">{{ $recon['ledger']['credits'] }}</td><td class="py-2 pr-4">{{ $recon['statement']['credits'] }}</td><td class="py-2">{{ $recon['differences']['credits'] }}</td></tr>
                        <tr class="border-b"><td class="py-2 pr-4">Payments ({{ $recon['ledger']['payments'] }}) + WHT ({{ $recon['ledger']['withholding'] }})</td><td class="py-2 pr-4">{{ $recon['ledger']['payments_and_withholding'] }}</td><td class="py-2 pr-4">{{ $recon['statement']['payments'] }}</td><td class="py-2">{{ $recon['differences']['payments'] }}</td></tr>
                        <tr class="font-semibold"><td class="py-2 pr-4">Closing Balance</td><td class="py-2 pr-4">{{ $recon['ledger']['closing'] }}</td><td class="py-2 pr-4">{{ $recon['statement']['closing'] }}</td><td class="py-2">{{ $recon['differences']['closing'] }}</td></tr>
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
