<x-filament-panels::page>
    @php($data = $this->statementData)
    @php($banks = $this->bankFilterOptions())

    <div class="hb-page">
        {{-- Filter Toolbar --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">Filter by Bank, Type &amp; Date</h2>
                <p class="hb-toolbar-sub">Filter by bank and optionally view only Credited (money in) or Debited (money out) transactions</p>
            </div>
            <div class="hb-toolbar-controls">
                <div class="hb-field">
                    <label for="filter-bank">Bank</label>
                    <select id="filter-bank" wire:model.live="filterBankId" class="hb-input">
                        <option value="">All Banks</option>
                        @foreach ($banks as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="hb-field">
                    <label for="filter-direction">Type</label>
                    <select id="filter-direction" wire:model.live="filterDirection" class="hb-input">
                        <option value="">All (Credit &amp; Debit)</option>
                        <option value="credit">Credited (Money In)</option>
                        <option value="debit">Debited (Money Out)</option>
                    </select>
                </div>
                <div class="hb-field">
                    <label for="filter-from">From</label>
                    <input id="filter-from" type="date" wire:model.live="filterDateFrom" class="hb-input hb-num" />
                </div>
                <div class="hb-field">
                    <label for="filter-to">To</label>
                    <input id="filter-to" type="date" wire:model.live="filterDateTo" class="hb-input hb-num" />
                </div>
            </div>
        </div>

        {{-- 3 Summary KPI Cards --}}
        <div class="hb-grid-3">
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total Credit (Money In)</span>
                    <span class="hb-icon-box hb-tone-emerald">
                        <x-filament::icon icon="heroicon-o-arrow-down-left" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="color: var(--hb-emerald-text);">ETB {{ \App\Support\Rounding::formatMoney($data['total_credit']) }}</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total Debit (Money Out)</span>
                    <span class="hb-icon-box hb-tone-crimson">
                        <x-filament::icon icon="heroicon-o-arrow-up-right" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="color: var(--hb-crimson-text);">ETB {{ \App\Support\Rounding::formatMoney($data['total_debit']) }}</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Net Balance</span>
                    <span class="hb-icon-box hb-tone-blue">
                        <x-filament::icon icon="heroicon-o-building-library" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($data['net']) }}</div>
            </div>
        </div>

        {{-- Transactions Table --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Bank Statement Transactions</h3>
                    <p class="hb-panel-sub">Unified Credit &amp; Debit ledger per bank</p>
                </div>
                <span class="hb-pill hb-tone-slate hb-num">{{ count($data['rows']) }} entries</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Bank</th>
                            <th>Sender's Name</th>
                            <th>Reference</th>
                            <th>Description</th>
                            <th class="hb-text-right">Credit (ETB)</th>
                            <th class="hb-text-right">Debit (ETB)</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data['rows'] as $row)
                            <tr>
                                <td class="hb-num" style="white-space: nowrap;">{{ $row['date'] }}</td>
                                <td style="font-weight: 600;">{{ $row['bank'] }}</td>
                                <td>{{ $row['sender_name'] }}</td>
                                <td class="hb-mono" style="font-weight: 600;">{{ $row['reference'] }}</td>
                                <td style="color: var(--hb-ink-secondary);">{{ $row['description'] }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 600; color: {{ (float) $row['credit'] > 0 ? 'var(--hb-emerald-text)' : 'var(--hb-ink-muted)' }};">
                                    {{ \App\Support\Rounding::formatMoney($row['credit']) }}
                                </td>
                                <td class="hb-text-right hb-num" style="font-weight: 600; color: {{ (float) $row['debit'] > 0 ? 'var(--hb-crimson-text)' : 'var(--hb-ink-muted)' }};">
                                    {{ \App\Support\Rounding::formatMoney($row['debit']) }}
                                </td>
                                <td>
                                    <span class="hb-pill {{ $row['status'] === 'matched' ? 'hb-tone-emerald' : 'hb-tone-amber' }}">
                                        {{ ucfirst((string) $row['status']) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="hb-empty">No bank transactions match the selected filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if (count($data['rows']) > 0)
                        <tfoot>
                            <tr style="background: var(--hb-surface-subtle); font-weight: 700;">
                                <td colspan="5" class="hb-text-right" style="padding: 12px 16px;">TOTAL</td>
                                <td class="hb-text-right hb-num" style="padding: 12px 16px; color: var(--hb-emerald-text);">{{ \App\Support\Rounding::formatMoney($data['total_credit']) }}</td>
                                <td class="hb-text-right hb-num" style="padding: 12px 16px; color: var(--hb-crimson-text);">{{ \App\Support\Rounding::formatMoney($data['total_debit']) }}</td>
                                <td class="hb-num" style="padding: 12px 16px;">Net: {{ \App\Support\Rounding::formatMoney($data['net']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
