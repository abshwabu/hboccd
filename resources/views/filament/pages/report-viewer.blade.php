<x-filament-panels::page>
    @php($reports = $this->availableReports)
    @php($result = $this->result)

    <div class="space-y-6">
        <x-filament::section heading="Report Filters">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4 text-sm">
                <div>
                    <label class="block font-medium">Report</label>
                    <select wire:model.live="reportKey" class="w-full rounded border p-2">
                        @foreach ($reports as $key => $def)
                            <option value="{{ $key }}">{{ $def->title() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-medium">Date From</label>
                    <input type="date" wire:model.live="dateFrom" class="w-full rounded border p-2" />
                </div>
                <div>
                    <label class="block font-medium">Date To</label>
                    <input type="date" wire:model.live="dateTo" class="w-full rounded border p-2" />
                </div>
                <div class="flex items-end gap-2">
                    <button type="button" wire:click="exportReport('xlsx')" class="rounded bg-primary-600 px-3 py-2 text-white">
                        Export Excel
                    </button>
                    <button type="button" wire:click="exportReport('pdf')" class="rounded bg-gray-700 px-3 py-2 text-white">
                        Export PDF
                    </button>
                </div>
            </div>
        </x-filament::section>

        @if ($result !== null)
            <x-filament::section :heading="$result->title">
                <div class="overflow-x-auto text-sm">
                    <table class="w-full border-collapse">
                        <thead>
                            <tr class="border-b bg-gray-50">
                                @foreach ($result->columns as $col)
                                    <th class="p-2 text-left font-semibold">{{ $col->label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($result->rows as $row)
                                <tr class="border-b">
                                    @foreach ($result->columns as $col)
                                        <td class="p-2">
                                            @if ($col->drillDownRoute !== null && isset($row['drill_down_url']))
                                                <a href="{{ $row['drill_down_url'] }}" class="text-primary-600 underline">
                                                    {{ $row[$col->key] ?? '' }}
                                                </a>
                                            @else
                                                {{ $row[$col->key] ?? '' }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($result->columns) }}" class="p-4 text-center text-gray-500">
                                        No data for the selected filters.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if ($result->summary !== [])
                            <tfoot>
                                <tr class="border-t bg-gray-100 font-bold">
                                    @foreach ($result->columns as $idx => $col)
                                        <td class="p-2">
                                            @if (array_key_exists($col->key, $result->summary))
                                                {{ $result->summary[$col->key] }}
                                            @elseif ($idx === 0)
                                                TOTAL
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </x-filament::section>
        @else
            <x-filament::section>
                <p class="text-sm text-gray-500">No reports registered yet.</p>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
