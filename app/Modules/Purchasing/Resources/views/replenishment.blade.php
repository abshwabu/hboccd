<x-filament-panels::page>
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex items-center gap-3">
                <label class="text-sm font-medium text-gray-700 dark:text-gray-200">Velocity Window (Days)</label>
                <input type="number" min="1" max="365" wire:model.live="windowDays" class="w-24 rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 text-sm" />
            </div>

            <x-filament::button type="button" wire:click="createDraftPoFromAll" icon="heroicon-o-document-plus">
                Create Draft PO from Suggestions
            </x-filament::button>
        </div>

        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 overflow-x-auto">
            @php($suggestions = $this->getSuggestions())
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b">
                        <th class="py-2 pr-3">SKU</th>
                        <th class="py-2 pr-3">Product</th>
                        <th class="py-2 pr-3">Avail + Transit</th>
                        <th class="py-2 pr-3">Min / Max</th>
                        <th class="py-2 pr-3">Avg Daily Issues</th>
                        <th class="py-2 pr-3">Suggested Cases</th>
                        <th class="py-2">Reasons</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($suggestions as $item)
                        <tr class="border-b">
                            <td class="py-2 pr-3 font-medium">{{ $item->productCode }}</td>
                            <td class="py-2 pr-3">{{ $item->productName }}</td>
                            <td class="py-2 pr-3">{{ $this->formatQty($item->effectiveStockUnits(), $item->unitsPerCase) }}</td>
                            <td class="py-2 pr-3">{{ $this->formatQty($item->minLevelUnits, $item->unitsPerCase) }} / {{ $this->formatQty($item->maxLevelUnits, $item->unitsPerCase) }}</td>
                            <td class="py-2 pr-3">{{ (string) $item->avgDailyIssueUnits }} u/day</td>
                            <td class="py-2 pr-3 font-semibold">{{ number_format($item->suggestedCases) }} cs</td>
                            <td class="py-2">{{ implode(', ', $item->reasons) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-4 text-center text-gray-500">All SKUs are above replenishment thresholds.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
