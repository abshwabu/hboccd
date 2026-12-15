<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm flex flex-wrap items-center gap-4 text-sm">
            <label class="flex items-center gap-2 font-medium">
                <input type="checkbox" wire:model.live="consolidated" class="rounded border-gray-300" />
                Consolidated (All Branches)
            </label>
            <input type="date" wire:model.live="fromDate" class="rounded-lg border-gray-300 text-xs" />
            <input type="date" wire:model.live="toDate" class="rounded-lg border-gray-300 text-xs" />
        </div>

        @php($r = $this->reports)
        <div class="grid gap-4 sm:grid-cols-3 text-sm">
            <div class="rounded-xl border bg-white p-4">
                <p class="text-xs text-gray-500">Trial Balance</p>
                <p class="font-bold">Dr {{ $r['trial_balance']['total_debit'] }} / Cr {{ $r['trial_balance']['total_credit'] }}</p>
            </div>
            <div class="rounded-xl border bg-white p-4">
                <p class="text-xs text-gray-500">Net Profit ({{ $fromDate }} to {{ $toDate }})</p>
                <p class="font-bold">{{ $r['income_statement']['net_profit'] }} ETB</p>
            </div>
            <div class="rounded-xl border bg-white p-4">
                <p class="text-xs text-gray-500">Balance Sheet</p>
                <p class="font-bold">Assets {{ $r['balance_sheet']['total_assets'] }} / L+E {{ $r['balance_sheet']['liabilities_and_equity'] }}</p>
            </div>
        </div>

        <div class="rounded-xl border bg-white p-4 text-xs space-y-1">
            <h2 class="text-sm font-bold text-gray-900">Ethiopian Tax Reports (Reports Only — No Filing)</h2>
            <p>Output VAT: <strong>{{ $r['tax']['output_vat'] }}</strong> | Input VAT: <strong>{{ $r['tax']['input_vat'] }}</strong> | Net VAT Payable: <strong>{{ $r['tax']['net_vat_payable'] }}</strong> ETB</p>
            <p>Withholding Tax Payable: <strong>{{ $r['tax']['withholding_payable'] }}</strong> ETB | Excise Cost: <strong>{{ $r['tax']['excise_cost'] }}</strong> ETB</p>
        </div>
    </div>
</x-filament-panels::page>
