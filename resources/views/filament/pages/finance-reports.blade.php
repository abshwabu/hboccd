<x-filament-panels::page>
    @php($r = $this->reports)

    <div class="hb-page">
        {{-- Filter Toolbar --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">Financial Statements &amp; Ethiopian Tax Summary</h2>
                <p class="hb-toolbar-sub">Open any statement below for the full account-by-account breakdown and CSV / PDF export</p>
            </div>
            <div class="hb-toolbar-controls">
                <label class="hb-field" style="cursor: pointer;">
                    <input type="checkbox" wire:model.live="consolidated" class="rounded" />
                    <span>Consolidated (All Branches)</span>
                </label>
                <div class="hb-field">
                    <label for="fin-from">From</label>
                    <input id="fin-from" type="date" wire:model.live="fromDate" class="hb-input hb-num" />
                </div>
                <div class="hb-field">
                    <label for="fin-to">To</label>
                    <input id="fin-to" type="date" wire:model.live="toDate" class="hb-input hb-num" />
                </div>
            </div>
        </div>

        {{-- 3 Clickable Statement Cards --}}
        <div class="hb-grid-3">
            <a href="{{ \App\Modules\Finance\Filament\Pages\TrialBalancePage::getUrl() }}" class="hb-kpi" style="text-decoration: none;">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Trial Balance</span>
                    <span class="hb-icon-box hb-tone-blue">
                        <x-filament::icon icon="heroicon-o-scale" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="font-size: 1.15rem;">
                    Dr {{ \App\Support\Rounding::formatMoney($r['trial_balance']['total_debit']) }} / Cr {{ \App\Support\Rounding::formatMoney($r['trial_balance']['total_credit']) }}
                </div>
                <div class="hb-kpi-sub" style="color: var(--hb-crimson); font-weight: 600;">
                    Open detailed Trial Balance &amp; Export →
                </div>
            </a>

            <a href="{{ \App\Modules\Finance\Filament\Pages\IncomeStatementPage::getUrl() }}" class="hb-kpi" style="text-decoration: none;">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Income Statement (P&amp;L)</span>
                    <span class="hb-icon-box hb-tone-emerald">
                        <x-filament::icon icon="heroicon-o-presentation-chart-line" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="font-size: 1.15rem;">
                    Net Profit: ETB {{ \App\Support\Rounding::formatMoney($r['income_statement']['net_profit']) }}
                </div>
                <div class="hb-kpi-sub" style="color: var(--hb-crimson); font-weight: 600;">
                    Open detailed P&amp;L &amp; Export →
                </div>
            </a>

            <a href="{{ \App\Modules\Finance\Filament\Pages\BalanceSheetPage::getUrl() }}" class="hb-kpi" style="text-decoration: none;">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Balance Sheet</span>
                    <span class="hb-icon-box hb-tone-slate">
                        <x-filament::icon icon="heroicon-o-building-office-2" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="font-size: 1.15rem;">
                    Assets {{ \App\Support\Rounding::formatMoney($r['balance_sheet']['total_assets']) }} / L+E {{ \App\Support\Rounding::formatMoney($r['balance_sheet']['liabilities_and_equity']) }}
                </div>
                <div class="hb-kpi-sub" style="color: var(--hb-crimson); font-weight: 600;">
                    Open detailed Balance Sheet &amp; Export →
                </div>
            </a>
        </div>

        {{-- Ethiopian Tax Reports Panel --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Ethiopian Tax Reports (Reports Only — No Filing)</h3>
                    <p class="hb-panel-sub">VAT, Withholding Tax (3%), and Excise Cost summary from {{ $fromDate }} to {{ $toDate }}</p>
                </div>
                <span class="hb-pill hb-tone-slate hb-num">{{ $fromDate }} → {{ $toDate }}</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Tax Category</th>
                            <th>Description</th>
                            <th class="hb-text-right">Amount (ETB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="font-weight: 600;">Output VAT (15%)</td>
                            <td style="color: var(--hb-ink-secondary);">VAT collected on posted sales invoices (Account 2100)</td>
                            <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($r['tax']['output_vat']) }}</td>
                        </tr>
                        <tr>
                            <td style="font-weight: 600;">Input VAT (15%)</td>
                            <td style="color: var(--hb-ink-secondary);">Recoverable VAT on supplier invoices (Account 1300)</td>
                            <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($r['tax']['input_vat']) }}</td>
                        </tr>
                        <tr style="background: var(--hb-surface-subtle);">
                            <td style="font-weight: 700;">Net VAT Payable</td>
                            <td style="color: var(--hb-ink-secondary);">Output VAT minus Input VAT</td>
                            <td class="hb-text-right hb-num" style="font-weight: 700; color: var(--hb-crimson-text);">{{ \App\Support\Rounding::formatMoney($r['tax']['net_vat_payable']) }}</td>
                        </tr>
                        <tr>
                            <td style="font-weight: 600;">Withholding Tax Payable</td>
                            <td style="color: var(--hb-ink-secondary);">Withholding tax withheld on supplier payments (Account 2110)</td>
                            <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($r['tax']['withholding_payable']) }}</td>
                        </tr>
                        <tr>
                            <td style="font-weight: 600;">Excise Cost</td>
                            <td style="color: var(--hb-ink-secondary);">Soft drinks (B) &amp; carbonated water (C) excise included in cost</td>
                            <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($r['tax']['excise_cost']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
