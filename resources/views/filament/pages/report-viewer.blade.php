<x-filament-panels::page>
    @php($reports = $this->availableReports)
    @php($result = $this->result)

    <div class="hb-page">
        {{-- Filter & Export Toolbar --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">Report Filters</h2>
                <p class="hb-toolbar-sub">Select a report and date range, then export to Excel or PDF</p>
            </div>
            <div class="hb-toolbar-controls">
                <div class="hb-field" style="min-width: 240px;">
                    <label for="report-select">Report</label>
                    <select id="report-select" wire:model.live="reportKey" class="hb-input">
                        @foreach ($reports as $key => $def)
                            <option value="{{ $key }}">{{ $def->title() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="hb-field">
                    <label for="report-date-from">Date From</label>
                    <input id="report-date-from" type="date" wire:model.live="dateFrom" class="hb-input hb-num" />
                </div>
                <div class="hb-field">
                    <label for="report-date-to">Date To</label>
                    <input id="report-date-to" type="date" wire:model.live="dateTo" class="hb-input hb-num" />
                </div>
                <div class="hb-field" style="gap: 8px;">
                    <button type="button" wire:click="exportReport('xlsx')" class="hb-btn hb-btn-solid">
                        Export Excel
                    </button>
                    <button type="button" wire:click="exportReport('pdf')" class="hb-btn hb-btn-outline">
                        Export PDF
                    </button>
                </div>
            </div>
        </div>

        @if ($result !== null)
            <div class="hb-panel">
                <div class="hb-panel-header">
                    <div>
                        <h3 class="hb-panel-title">{{ $result->title }}</h3>
                        <p class="hb-panel-sub">Showing {{ count($result->rows) }} {{ count($result->rows) === 1 ? 'row' : 'rows' }}</p>
                    </div>
                    <span class="hb-pill hb-tone-slate hb-num">{{ $this->dateFrom }} → {{ $this->dateTo }}</span>
                </div>

                <div class="hb-table-wrap">
                    <table class="hb-table">
                        <thead>
                            <tr>
                                @foreach ($result->columns as $col)
                                    <th>{{ $col->label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($result->rows as $row)
                                <tr>
                                    @foreach ($result->columns as $col)
                                        @php($rawVal = $row[$col->key] ?? '')
                                        @php($displayVal = match ($col->type) {
                                            'money' => is_numeric($rawVal) ? \App\Support\Rounding::formatMoney($rawVal) : $rawVal,
                                            'integer', 'number' => is_numeric($rawVal) ? \App\Support\Rounding::formatInt($rawVal) : $rawVal,
                                            default => $rawVal,
                                        })
                                        <td class="{{ in_array($col->type, ['money', 'integer', 'number', 'percent'], true) ? 'hb-num' : '' }}">
                                            @if ($col->drillDownRoute !== null && isset($row['drill_down_url']))
                                                <a href="{{ $row['drill_down_url'] }}" style="color: var(--hb-crimson); text-decoration: underline; font-weight: 600;">
                                                    {{ $displayVal }}
                                                </a>
                                            @else
                                                {{ $displayVal }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ max(1, count($result->columns)) }}" class="hb-empty">
                                        No data for the selected filters.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if ($result->summary !== [])
                            <tfoot>
                                <tr style="background: var(--hb-surface-subtle); font-weight: 700;">
                                    @foreach ($result->columns as $idx => $col)
                                        @php($sumRaw = $result->summary[$col->key] ?? null)
                                        @php($sumDisplay = $sumRaw !== null ? match ($col->type) {
                                            'money' => is_numeric($sumRaw) ? \App\Support\Rounding::formatMoney($sumRaw) : $sumRaw,
                                            'integer', 'number' => is_numeric($sumRaw) ? \App\Support\Rounding::formatInt($sumRaw) : $sumRaw,
                                            default => $sumRaw,
                                        } : null)
                                        <td style="padding: 12px 16px;" class="{{ in_array($col->type, ['money', 'integer', 'number', 'percent'], true) ? 'hb-num' : '' }}">
                                            @if ($sumDisplay !== null)
                                                {{ $sumDisplay }}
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
            </div>
        @else
            <div class="hb-panel">
                <div class="hb-empty">No reports registered yet.</div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
