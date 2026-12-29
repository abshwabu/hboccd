<x-filament-panels::page>
    @php($r = $this->report)

    <div class="hb-page">
        {{-- Filter Toolbar --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">Trial Balance — {{ $this->scopeLabel }}</h2>
                <p class="hb-toolbar-sub">All posted General Ledger accounts with cumulative Debits, Credits, and Net Balances as of {{ $asOfDate }}</p>
            </div>
            <div class="hb-toolbar-controls">
                <label class="hb-field" style="cursor: pointer;">
                    <input type="checkbox" wire:model.live="consolidated" class="rounded" />
                    <span>Consolidated (All Branches)</span>
                </label>
                <div class="hb-field">
                    <label for="tb-as-of">As Of</label>
                    <input id="tb-as-of" type="date" wire:model.live="asOfDate" class="hb-input hb-num" />
                </div>
            </div>
        </div>

        {{-- 3 Summary KPI Cards --}}
        <div class="hb-grid-3">
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total Debits</span>
                    <span class="hb-icon-box hb-tone-blue">
                        <x-filament::icon icon="heroicon-o-arrow-trending-up" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($r['total_debit']) }}</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total Credits</span>
                    <span class="hb-icon-box hb-tone-slate">
                        <x-filament::icon icon="heroicon-o-arrow-trending-down" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($r['total_credit']) }}</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Ledger Integrity</span>
                    <span class="hb-icon-box {{ $r['balanced'] ? 'hb-tone-emerald' : 'hb-tone-crimson' }}">
                        <x-filament::icon icon="heroicon-o-scale" />
                    </span>
                </div>
                <div class="hb-kpi-value" style="color: {{ $r['balanced'] ? 'var(--hb-emerald-text)' : 'var(--hb-crimson-text)' }};">
                    {{ $r['balanced'] ? 'Balanced ✓' : 'Out of Balance' }}
                </div>
            </div>
        </div>

        {{-- Detailed Account Table --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Account-by-Account Trial Balance</h3>
                    <p class="hb-panel-sub">{{ count($r['accounts']) }} active account(s) with posted journal movements</p>
                </div>
                <span class="hb-pill hb-tone-slate hb-num">As of {{ $asOfDate }}</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Account Name</th>
                            <th>Type</th>
                            <th class="hb-text-right">Debit (ETB)</th>
                            <th class="hb-text-right">Credit (ETB)</th>
                            <th class="hb-text-right">Net Balance (ETB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($r['accounts'] as $acct)
                            @php($tone = match ($acct['type']) {
                                'asset' => 'hb-tone-blue',
                                'liability' => 'hb-tone-amber',
                                'equity' => 'hb-tone-slate',
                                'income' => 'hb-tone-emerald',
                                'expense' => 'hb-tone-crimson',
                                default => 'hb-tone-slate',
                            })
                            <tr>
                                <td class="hb-mono" style="font-weight: 700;">{{ $acct['code'] }}</td>
                                <td style="font-weight: 600;">{{ $acct['name'] }}</td>
                                <td><span class="hb-pill {{ $tone }}">{{ ucfirst((string) $acct['type']) }}</span></td>
                                <td class="hb-text-right hb-num">{{ \App\Support\Rounding::formatMoney($acct['debit']) }}</td>
                                <td class="hb-text-right hb-num">{{ \App\Support\Rounding::formatMoney($acct['credit']) }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($acct['net']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="hb-empty">No posted journal entries found as of {{ $asOfDate }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if (count($r['accounts']) > 0)
                        <tfoot>
                            <tr style="background: var(--hb-surface-subtle); font-weight: 700;">
                                <td colspan="3" class="hb-text-right" style="padding: 12px 16px;">TOTAL</td>
                                <td class="hb-text-right hb-num" style="padding: 12px 16px;">{{ \App\Support\Rounding::formatMoney($r['total_debit']) }}</td>
                                <td class="hb-text-right hb-num" style="padding: 12px 16px;">{{ \App\Support\Rounding::formatMoney($r['total_credit']) }}</td>
                                <td class="hb-text-right hb-num" style="padding: 12px 16px; color: {{ $r['balanced'] ? 'var(--hb-emerald-text)' : 'var(--hb-crimson-text)' }};">
                                    {{ $r['balanced'] ? '0.00' : 'Mismatch' }}
                                </td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
