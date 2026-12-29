<x-filament-panels::page>
    @php($r = $this->report)

    <div class="hb-page">
        {{-- Filter Toolbar --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">Balance Sheet — {{ $this->scopeLabel }}</h2>
                <p class="hb-toolbar-sub">Statement of Financial Position (Assets = Liabilities + Equity) as of {{ $asOfDate }}</p>
            </div>
            <div class="hb-toolbar-controls">
                <label class="hb-field" style="cursor: pointer;">
                    <input type="checkbox" wire:model.live="consolidated" class="rounded" />
                    <span>Consolidated (All Branches)</span>
                </label>
                <div class="hb-field">
                    <label for="bs-as-of">As Of</label>
                    <input id="bs-as-of" type="date" wire:model.live="asOfDate" class="hb-input hb-num" />
                </div>
            </div>
        </div>

        {{-- 3 Summary KPI Cards --}}
        <div class="hb-grid-3">
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total Assets</span>
                    <span class="hb-icon-box hb-tone-blue">
                        <x-filament::icon icon="heroicon-o-building-office-2" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($r['total_assets']) }}</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total Liabilities</span>
                    <span class="hb-icon-box hb-tone-amber">
                        <x-filament::icon icon="heroicon-o-document-text" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($r['total_liabilities']) }}</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total Liabilities &amp; Equity</span>
                    <span class="hb-icon-box {{ $r['balanced'] ? 'hb-tone-emerald' : 'hb-tone-crimson' }}">
                        <x-filament::icon icon="heroicon-o-scale" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="color: {{ $r['balanced'] ? 'var(--hb-emerald-text)' : 'var(--hb-crimson-text)' }};">
                    ETB {{ \App\Support\Rounding::formatMoney($r['liabilities_and_equity']) }}
                </div>
            </div>
        </div>

        {{-- Assets Table --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Assets</h3>
                    <p class="hb-panel-sub">Cash, Bank, Receivables, Inventory, Input VAT, and Fixed Assets (1xxx)</p>
                </div>
                <span class="hb-pill hb-tone-blue hb-num">ETB {{ \App\Support\Rounding::formatMoney($r['total_assets']) }}</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Asset Account</th>
                            <th class="hb-text-right">Balance (ETB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($r['assets'] as $row)
                            <tr>
                                <td class="hb-mono" style="font-weight: 700;">{{ $row['code'] }}</td>
                                <td style="font-weight: 600;">{{ $row['name'] }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="hb-empty">No asset account balances recorded as of {{ $asOfDate }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if (count($r['assets']) > 0)
                        <tfoot>
                            <tr style="background: var(--hb-surface-subtle); font-weight: 700;">
                                <td colspan="2" class="hb-text-right" style="padding: 12px 16px;">TOTAL ASSETS</td>
                                <td class="hb-text-right hb-num" style="padding: 12px 16px;">{{ \App\Support\Rounding::formatMoney($r['total_assets']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- Liabilities Table --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Liabilities</h3>
                    <p class="hb-panel-sub">Accounts Payable, GRNI, Output VAT, Withholding Tax, and Customer Empties Deposits (2xxx)</p>
                </div>
                <span class="hb-pill hb-tone-amber hb-num">ETB {{ \App\Support\Rounding::formatMoney($r['total_liabilities']) }}</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Liability Account</th>
                            <th class="hb-text-right">Balance (ETB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($r['liabilities'] as $row)
                            <tr>
                                <td class="hb-mono" style="font-weight: 700;">{{ $row['code'] }}</td>
                                <td style="font-weight: 600;">{{ $row['name'] }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="hb-empty">No liability account balances recorded as of {{ $asOfDate }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if (count($r['liabilities']) > 0)
                        <tfoot>
                            <tr style="background: var(--hb-surface-subtle); font-weight: 700;">
                                <td colspan="2" class="hb-text-right" style="padding: 12px 16px;">TOTAL LIABILITIES</td>
                                <td class="hb-text-right hb-num" style="padding: 12px 16px;">{{ \App\Support\Rounding::formatMoney($r['total_liabilities']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- Equity & Current Period Earnings Table --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Equity &amp; Current Period Earnings</h3>
                    <p class="hb-panel-sub">Owner Capital, Retained Earnings (3xxx), and Net Profit / (Loss) to date</p>
                </div>
                <span class="hb-pill {{ $r['balanced'] ? 'hb-tone-emerald' : 'hb-tone-crimson' }}">
                    {{ $r['balanced'] ? 'Assets = L + E ✓' : 'Out of Balance' }}
                </span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Equity Account</th>
                            <th class="hb-text-right">Balance (ETB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($r['equity'] as $row)
                            <tr>
                                <td class="hb-mono" style="font-weight: 700;">{{ $row['code'] }}</td>
                                <td style="font-weight: 600;">{{ $row['name'] }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($row['amount']) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td class="hb-mono" style="color: var(--hb-ink-muted);">—</td>
                            <td style="font-weight: 600;">Current Period Earnings (Net Profit / Loss)</td>
                            <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($r['current_earnings']) }}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr style="background: var(--hb-surface-subtle); font-weight: 700;">
                            <td colspan="2" class="hb-text-right" style="padding: 12px 16px;">TOTAL LIABILITIES &amp; EQUITY</td>
                            <td class="hb-text-right hb-num" style="padding: 12px 16px;">{{ \App\Support\Rounding::formatMoney($r['liabilities_and_equity']) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
