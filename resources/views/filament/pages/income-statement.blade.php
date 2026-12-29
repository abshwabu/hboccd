<x-filament-panels::page>
    @php($r = $this->report)
    @php($totalRevFloat = (float) $r['total_income'])
    @php($netProfitFloat = (float) $r['net_profit'])

    <div class="hb-page">
        {{-- Filter Toolbar --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">Income Statement (Profit &amp; Loss) — {{ $this->scopeLabel }}</h2>
                <p class="hb-toolbar-sub">Detailed revenue, cost of goods sold, operating expenses, and net profit from {{ $fromDate }} to {{ $toDate }}</p>
            </div>
            <div class="hb-toolbar-controls">
                <label class="hb-field" style="cursor: pointer;">
                    <input type="checkbox" wire:model.live="consolidated" class="rounded" />
                    <span>Consolidated (All Branches)</span>
                </label>
                <div class="hb-field">
                    <label for="pl-from">From</label>
                    <input id="pl-from" type="date" wire:model.live="fromDate" class="hb-input hb-num" />
                </div>
                <div class="hb-field">
                    <label for="pl-to">To</label>
                    <input id="pl-to" type="date" wire:model.live="toDate" class="hb-input hb-num" />
                </div>
            </div>
        </div>

        {{-- 3 Summary KPI Cards --}}
        <div class="hb-grid-3">
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total Revenue</span>
                    <span class="hb-icon-box hb-tone-emerald">
                        <x-filament::icon icon="heroicon-o-arrow-down-left" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="color: var(--hb-emerald-text);">ETB {{ \App\Support\Rounding::formatMoney($r['total_income']) }}</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total COGS &amp; Expenses</span>
                    <span class="hb-icon-box hb-tone-crimson">
                        <x-filament::icon icon="heroicon-o-arrow-up-right" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="color: var(--hb-crimson-text);">ETB {{ \App\Support\Rounding::formatMoney($r['total_expenses']) }}</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Net Profit / (Loss)</span>
                    <span class="hb-icon-box {{ $netProfitFloat >= 0 ? 'hb-tone-emerald' : 'hb-tone-crimson' }}">
                        <x-filament::icon icon="heroicon-o-presentation-chart-line" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="color: {{ $netProfitFloat >= 0 ? 'var(--hb-emerald-text)' : 'var(--hb-crimson-text)' }};">
                    ETB {{ \App\Support\Rounding::formatMoney($r['net_profit']) }}
                </div>
            </div>
        </div>

        {{-- Revenue Section --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Revenue &amp; Other Income</h3>
                    <p class="hb-panel-sub">All posted income accounts (4xxx) for the selected period</p>
                </div>
                <span class="hb-pill hb-tone-emerald hb-num">ETB {{ \App\Support\Rounding::formatMoney($r['total_income']) }}</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Account Name</th>
                            <th class="hb-text-right">% of Revenue</th>
                            <th class="hb-text-right">Amount (ETB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($r['income'] as $row)
                            @php($pct = $totalRevFloat > 0 ? number_format(((float) $row['amount'] / $totalRevFloat) * 100, 1).'%' : '—')
                            <tr>
                                <td class="hb-mono" style="font-weight: 700;">{{ $row['code'] }}</td>
                                <td style="font-weight: 600;">{{ $row['name'] }}</td>
                                <td class="hb-text-right hb-num" style="color: var(--hb-ink-muted);">{{ $pct }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 600; color: var(--hb-emerald-text);">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="hb-empty">No revenue posted in this date range.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if (count($r['income']) > 0)
                        <tfoot>
                            <tr style="background: var(--hb-surface-subtle); font-weight: 700;">
                                <td colspan="3" class="hb-text-right" style="padding: 12px 16px;">TOTAL REVENUE</td>
                                <td class="hb-text-right hb-num" style="padding: 12px 16px; color: var(--hb-emerald-text);">{{ \App\Support\Rounding::formatMoney($r['total_income']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- COGS & Operating Expenses Section --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Cost of Goods Sold &amp; Operating Expenses</h3>
                    <p class="hb-panel-sub">All posted COGS (5xxx) and operating expense accounts (6xxx)</p>
                </div>
                <span class="hb-pill hb-tone-crimson hb-num">ETB {{ \App\Support\Rounding::formatMoney($r['total_expenses']) }}</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Account Name</th>
                            <th class="hb-text-right">% of Revenue</th>
                            <th class="hb-text-right">Amount (ETB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($r['expenses'] as $row)
                            @php($pct = $totalRevFloat > 0 ? number_format(((float) $row['amount'] / $totalRevFloat) * 100, 1).'%' : '—')
                            <tr>
                                <td class="hb-mono" style="font-weight: 700;">{{ $row['code'] }}</td>
                                <td style="font-weight: 600;">{{ $row['name'] }}</td>
                                <td class="hb-text-right hb-num" style="color: var(--hb-ink-muted);">{{ $pct }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 600; color: var(--hb-crimson-text);">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="hb-empty">No COGS or operating expenses posted in this date range.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if (count($r['expenses']) > 0)
                        <tfoot>
                            <tr style="background: var(--hb-surface-subtle); font-weight: 700;">
                                <td colspan="3" class="hb-text-right" style="padding: 12px 16px;">TOTAL COGS &amp; EXPENSES</td>
                                <td class="hb-text-right hb-num" style="padding: 12px 16px; color: var(--hb-crimson-text);">{{ \App\Support\Rounding::formatMoney($r['total_expenses']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- Net Profit Summary Bar --}}
        <div class="hb-panel" style="padding: 18px 22px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;">
            <div>
                <div style="font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--hb-ink-muted);">Bottom Line ({{ $fromDate }} → {{ $toDate }})</div>
                <div style="font-size: 1.05rem; font-weight: 700; color: var(--hb-ink);">Net Profit / (Loss)</div>
            </div>
            <div class="hb-num" style="font-size: 1.5rem; font-weight: 800; color: {{ $netProfitFloat >= 0 ? 'var(--hb-emerald-text)' : 'var(--hb-crimson-text)' }};">
                ETB {{ \App\Support\Rounding::formatMoney($r['net_profit']) }}
            </div>
        </div>
    </div>
</x-filament-panels::page>
