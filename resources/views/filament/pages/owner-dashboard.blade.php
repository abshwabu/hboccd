<x-filament-panels::page>
    @php
        $d = $this->dashboard;

        $cashVal = (float) str_replace(',', '', (string) $d['cash_position']['cash_etb']);
        $bankVal = (float) str_replace(',', '', (string) $d['cash_position']['bank_etb']);
        $cashTotalAbs = abs($cashVal) + abs($bankVal);
        $bankSharePct = $cashTotalAbs > 0 ? min(100, max(0, round((abs($bankVal) / $cashTotalAbs) * 100))) : 50;

        $recTotal = (float) str_replace(',', '', (string) $d['receivables']['total_etb']);
        $recOverdue = (float) str_replace(',', '', (string) $d['receivables']['overdue_etb']);
        $overduePct = $recTotal > 0 ? min(100, max(0, round(($recOverdue / $recTotal) * 100, 1))) : 0;

        $exceptionsTotal = (int) $d['open_claims']['count']
            + (int) $d['pending_approvals_and_exceptions']['pending_approvals']
            + (int) $d['pending_approvals_and_exceptions']['open_deviations'];

        $salesTotalCurrent = collect($d['sales_by_branch_and_channel'])
            ->sum(static fn (array $r): float => (float) str_replace(',', '', (string) $r['current_etb']));
        $salesTotalPrev = collect($d['sales_by_branch_and_channel'])
            ->sum(static fn (array $r): float => (float) str_replace(',', '', (string) $r['previous_etb']));
        $salesTotalDelta = $salesTotalCurrent - $salesTotalPrev;
    @endphp

    <div class="hb-page">
        {{-- Interactive Executive Filter Bar --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">
                    {{ $this->consolidated ? 'Consolidated Enterprise Overview' : 'Active Branch Executive Overview' }}
                </h2>
                <p class="hb-toolbar-sub hb-num">
                    Period {{ $d['date_from'] }} to {{ $d['date_to'] }} · Compared against {{ $d['previous_from'] }} to {{ $d['previous_to'] }}
                </p>
            </div>

            <div class="hb-toolbar-controls">
                <div class="hb-field">
                    <label for="owner-date-from">From</label>
                    <input id="owner-date-from" type="date" wire:model.live="dateFrom" class="hb-input hb-num" />
                </div>
                <div class="hb-field">
                    <label for="owner-date-to">To</label>
                    <input id="owner-date-to" type="date" wire:model.live="dateTo" class="hb-input hb-num" />
                </div>
                <div class="hb-segmented" role="group" aria-label="Scope">
                    <button
                        type="button"
                        wire:click="$set('consolidated', true)"
                        class="hb-segmented-btn {{ $this->consolidated ? 'is-active' : '' }}"
                    >
                        Consolidated
                    </button>
                    <button
                        type="button"
                        wire:click="$set('consolidated', false)"
                        class="hb-segmented-btn {{ ! $this->consolidated ? 'is-active' : '' }}"
                    >
                        Current Branch
                    </button>
                </div>
            </div>
        </div>

        {{-- Plain-English Guide for Non-Technical Managers --}}
        <details class="hb-details">
            <summary>
                <span style="display: inline-flex; align-items: center; gap: 10px;">
                    <span class="hb-icon-box hb-tone-blue" style="width: 28px; height: 28px; border-radius: 8px;">
                        <x-filament::icon icon="heroicon-o-information-circle" />
                    </span>
                    <span>How to read this dashboard (Quick Guide)</span>
                </span>
                <span class="hb-pill hb-tone-slate">Guide</span>
            </summary>
            <div class="hb-details-body">
                <div class="hb-glossary-grid">
                    <div class="hb-glossary-item">
                        <p class="hb-glossary-term">1. Pick Dates &amp; Scope Above</p>
                        <p class="hb-glossary-def">Choose <strong>Consolidated</strong> to combine all branches, or <strong>Current Branch</strong> to focus on one depot. Numbers update automatically when you change dates.</p>
                    </div>
                    <div class="hb-glossary-item">
                        <p class="hb-glossary-term">2. Check Cash, Stock &amp; Overdue Credit</p>
                        <p class="hb-glossary-def"><strong>Cash Position</strong> is money in cashbooks + banks. <strong>Accounts Receivable</strong> shows unpaid customer credit — watch the red <strong>Overdue</strong> pill.</p>
                    </div>
                    <div class="hb-glossary-item">
                        <p class="hb-glossary-term">3. Green = Good, Red = Needs Action</p>
                        <p class="hb-glossary-def">In Sales, green (+ETB) means growth over the previous period. In KPI Scorecards, <strong>On Target</strong> meets your standard and <strong>Breach</strong> needs follow-up.</p>
                    </div>
                </div>
            </div>
        </details>

        {{-- 4 Executive Financial Hero Cards --}}
        <div class="hb-grid-4">
            {{-- Cash Position --}}
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Cash Position</span>
                    <span class="hb-icon-box hb-tone-emerald">
                        <x-filament::icon icon="heroicon-o-banknotes" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($d['cash_position']['total_etb']) }}</div>
                <div style="display: flex; flex-direction: column; gap: 6px;">
                    <div class="hb-progress-track">
                        <div class="hb-progress-fill hb-fill-emerald" style="width: {{ $bankSharePct }}%;"></div>
                    </div>
                    <div class="hb-kpi-foot" style="padding-top: 8px;">
                        <span>Cash: <strong class="hb-num">ETB {{ \App\Support\Rounding::formatMoney($d['cash_position']['cash_etb']) }}</strong></span>
                        <span>Bank: <strong class="hb-num">ETB {{ \App\Support\Rounding::formatMoney($d['cash_position']['bank_etb']) }}</strong></span>
                    </div>
                </div>
            </div>

            {{-- Stock Value --}}
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Inventory Valuation</span>
                    <span class="hb-icon-box hb-tone-amber">
                        <x-filament::icon icon="heroicon-o-cube" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($d['stock_value_etb']) }}</div>
                <div class="hb-kpi-foot">
                    <span>Available stock (weighted avg)</span>
                    <span class="hb-pill hb-tone-slate">FEFO</span>
                </div>
            </div>

            {{-- Receivables --}}
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Accounts Receivable</span>
                    <span class="hb-icon-box {{ $recOverdue > 0 ? 'hb-tone-crimson' : 'hb-tone-blue' }}">
                        <x-filament::icon icon="heroicon-o-credit-card" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($d['receivables']['total_etb']) }}</div>
                <div class="hb-kpi-foot">
                    <span>Overdue ({{ $overduePct }}%)</span>
                    <span class="hb-pill {{ $recOverdue > 0 ? 'hb-tone-crimson' : 'hb-tone-emerald' }} hb-num">
                        ETB {{ \App\Support\Rounding::formatMoney($d['receivables']['overdue_etb']) }}
                    </span>
                </div>
            </div>

            {{-- Governance & Exceptions --}}
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Controls &amp; Exceptions</span>
                    <span class="hb-icon-box {{ $exceptionsTotal > 0 ? 'hb-tone-amber' : 'hb-tone-emerald' }}">
                        <x-filament::icon icon="heroicon-o-shield-exclamation" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">{{ number_format($exceptionsTotal) }} <span style="font-size: 0.75rem; font-weight: 500; color: var(--hb-ink-muted);">open items</span></div>
                <div class="hb-kpi-foot">
                    <span>Claims: <strong class="hb-num">{{ $d['open_claims']['count'] }}</strong> (ETB {{ \App\Support\Rounding::formatMoney($d['open_claims']['total_etb']) }})</span>
                    <span>Appr: <strong class="hb-num">{{ $d['pending_approvals_and_exceptions']['pending_approvals'] }}</strong> · Dev: <strong class="hb-num">{{ $d['pending_approvals_and_exceptions']['open_deviations'] }}</strong></span>
                </div>
            </div>
        </div>

        {{-- Sales by Branch & Channel --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Sales Performance by Branch &amp; Channel</h3>
                    <p class="hb-panel-sub hb-num">Posted net sales ({{ $d['date_from'] }} to {{ $d['date_to'] }}) vs prior period</p>
                </div>
                @if (count($d['sales_by_branch_and_channel']) > 0)
                    <span class="hb-pill {{ $salesTotalDelta >= 0 ? 'hb-tone-emerald' : 'hb-tone-crimson' }} hb-num">
                        {{ $salesTotalDelta >= 0 ? '+' : '' }}ETB {{ number_format($salesTotalDelta, 2) }} net &Delta;
                    </span>
                @endif
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Branch</th>
                            <th>Channel</th>
                            <th class="hb-text-right">Current Period</th>
                            <th class="hb-text-right">Previous Period</th>
                            <th class="hb-text-right">Variance (&Delta;)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['sales_by_branch_and_channel'] as $row)
                            @php
                                $deltaNum = (float) str_replace(',', '', (string) $row['delta_etb']);
                                $channelTone = match (strtolower((string) $row['channel'])) {
                                    'depot' => 'crimson',
                                    'van' => 'blue',
                                    'delivery' => 'amber',
                                    default => 'slate',
                                };
                            @endphp
                            <tr>
                                <td><strong class="hb-mono">{{ $row['branch_code'] }}</strong></td>
                                <td>
                                    <span class="hb-pill hb-tone-{{ $channelTone }}">
                                        {{ strtoupper($row['channel']) }}
                                    </span>
                                </td>
                                <td class="hb-text-right hb-num" style="font-weight: 600;">ETB {{ \App\Support\Rounding::formatMoney($row['current_etb']) }}</td>
                                <td class="hb-text-right hb-num" style="color: var(--hb-ink-muted);">ETB {{ \App\Support\Rounding::formatMoney($row['previous_etb']) }}</td>
                                <td class="hb-text-right">
                                    <span class="hb-pill {{ $deltaNum > 0 ? 'hb-tone-emerald' : ($deltaNum < 0 ? 'hb-tone-crimson' : 'hb-tone-slate') }} hb-num">
                                        {{ $deltaNum > 0 ? '+' : '' }}ETB {{ \App\Support\Rounding::formatMoney($row['delta_etb']) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="hb-empty">No posted sales in the selected periods.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Empties Exposure (Returnable Bottles & Crates) --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Returnables &amp; Empties Exposure</h3>
                    <p class="hb-panel-sub">Outstanding returnable glass bottles and plastic crates with customers and bottler</p>
                </div>
                <span class="hb-pill hb-tone-crimson">RGB &amp; Crates</span>
            </div>
            <div class="hb-panel-body">
                <div class="hb-grid-2">
                    <div class="hb-subcard">
                        <div class="hb-kpi-head">
                            <span class="hb-kpi-label">Held by Customers</span>
                            <span class="hb-icon-box hb-tone-blue">
                                <x-filament::icon icon="heroicon-o-users" />
                            </span>
                        </div>
                        <div class="hb-kpi-value hb-num">
                            {{ number_format((int) $d['empties_exposure']['customer_cases']) }}
                            <span style="font-size: 0.8125rem; font-weight: 500; color: var(--hb-ink-muted);">cases</span>
                        </div>
                        <div class="hb-kpi-foot">
                            <span>Deposit Valuation</span>
                            <strong class="hb-num">ETB {{ \App\Support\Rounding::formatMoney($d['empties_exposure']['customer_etb']) }}</strong>
                        </div>
                    </div>

                    <div class="hb-subcard">
                        <div class="hb-kpi-head">
                            <span class="hb-kpi-label">Bottler Account (Coca-Cola)</span>
                            <span class="hb-icon-box hb-tone-crimson">
                                <x-filament::icon icon="heroicon-o-building-office-2" />
                            </span>
                        </div>
                        <div class="hb-kpi-value hb-num">
                            {{ number_format((int) $d['empties_exposure']['bottler_cases']) }}
                            <span style="font-size: 0.8125rem; font-weight: 500; color: var(--hb-ink-muted);">cases</span>
                        </div>
                        <div class="hb-kpi-foot">
                            <span>Deposit Valuation</span>
                            <strong class="hb-num">ETB {{ \App\Support\Rounding::formatMoney($d['empties_exposure']['bottler_etb']) }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- KPI Scorecards --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Operational KPI Scorecards</h3>
                    <p class="hb-panel-sub">Warehouse, inventory accuracy, FEFO compliance, and returnables variance benchmarks</p>
                </div>
                <span class="hb-pill hb-tone-slate">{{ count($d['kpi_tiles']) }} metrics</span>
            </div>
            <div class="hb-panel-body">
                <div class="hb-grid-5">
                    @foreach ($d['kpi_tiles'] as $tile)
                        @php
                            $statusTone = match ($tile['status']) {
                                'on_target' => 'emerald',
                                'breach' => 'crimson',
                                default => 'amber',
                            };
                            $statusLabel = match ($tile['status']) {
                                'on_target' => 'On Target',
                                'breach' => 'Breach',
                                default => 'No Data',
                            };
                            $fillClass = match ($tile['status']) {
                                'on_target' => 'hb-fill-emerald',
                                'breach' => 'hb-fill-crimson',
                                default => 'hb-fill-amber',
                            };
                            $actualFloat = (float) $tile['actual'];
                            $targetFloat = max(0.01, (float) $tile['target']);
                            $barPct = $tile['status'] === 'warning'
                                ? 0
                                : min(100, max(8, round(($actualFloat / $targetFloat) * 100)));
                        @endphp
                        <div class="hb-subcard">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                <span style="font-size: 0.75rem; font-weight: 700; color: var(--hb-ink-secondary);">{{ $tile['label'] }}</span>
                            </div>
                            <div class="hb-kpi-value hb-num" style="font-size: 1.375rem;">
                                {{ $tile['actual'] }}{{ $tile['unit'] }}
                            </div>
                            <div class="hb-progress-track">
                                <div class="hb-progress-fill {{ $fillClass }}" style="width: {{ $barPct }}%;"></div>
                            </div>
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-top: 2px;">
                                <span class="hb-num" style="font-size: 0.7rem; color: var(--hb-ink-muted);">
                                    Target {{ $tile['target'] }}{{ $tile['unit'] }}
                                </span>
                                <span class="hb-pill hb-tone-{{ $statusTone }}">
                                    <span class="hb-pill-dot" aria-hidden="true"></span>
                                    {{ $statusLabel }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
