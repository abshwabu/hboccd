<x-filament-panels::page>
    @php
        $depotTotalQty = collect($depotStock)->sum(static fn (array $r): int => (int) ($r['qty'] ?? 0));
        $depotTotalValue = collect($depotStock)->sum(static fn (array $r): float => (float) str_replace(',', '', (string) ($r['value_etb'] ?? '0')));
        $customerTotalValue = collect($customerBalances)->sum(static fn (array $e): float => (float) str_replace(',', '', (string) $e['balance']->totalValueEtb));
        $bottlerTotalValue = collect($bottlerBalances)->sum(static fn (array $e): float => (float) str_replace(',', '', (string) $e['balance']->totalValueEtb));
    @endphp

    <div class="hb-page">
        {{-- Top 3 Summary KPI Cards --}}
        <div class="hb-grid-3">
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Depot Empties Yard</span>
                    <span class="hb-icon-box hb-tone-crimson">
                        <x-filament::icon icon="heroicon-o-archive-box" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ number_format($depotTotalValue, 2) }}</div>
                <div class="hb-kpi-foot">
                    <span>Units on hand</span>
                    <strong class="hb-num">{{ number_format($depotTotalQty) }}</strong>
                </div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Held by Customers</span>
                    <span class="hb-icon-box hb-tone-blue">
                        <x-filament::icon icon="heroicon-o-users" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ number_format($customerTotalValue, 2) }}</div>
                <div class="hb-kpi-foot">
                    <span>Accounts with balances</span>
                    <strong class="hb-num">{{ count($customerBalances) }}</strong>
                </div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Bottler Account (Coca-Cola)</span>
                    <span class="hb-icon-box hb-tone-amber">
                        <x-filament::icon icon="heroicon-o-building-office-2" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ number_format($bottlerTotalValue, 2) }}</div>
                <div class="hb-kpi-foot">
                    <span>Bottler ledger accounts</span>
                    <strong class="hb-num">{{ count($bottlerBalances) }}</strong>
                </div>
            </div>
        </div>

        {{-- Depot Empties Stock Table --}}
        <section class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h2 class="hb-panel-title">Depot Empties Stock (Bottles, Crates &amp; Pallets)</h2>
                    <p class="hb-panel-sub">Returnable glass bottles, plastic crates, and pallets currently held in the branch yard</p>
                </div>
                <a href="{{ url('/admin/empties-receipts') }}" class="hb-pill hb-tone-crimson" style="text-decoration: none; padding: 6px 12px;">
                    Empties Receipts &rarr;
                </a>
            </div>
            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Item</th>
                            <th>Type</th>
                            <th>Condition</th>
                            <th class="hb-text-right">Qty</th>
                            <th class="hb-text-right">Deposit (ETB)</th>
                            <th class="hb-text-right">Value (ETB)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($depotStock as $row)
                            @php
                                $condTone = match (strtolower((string) $row['condition'])) {
                                    'good', 'usable' => 'emerald',
                                    'damaged', 'broken' => 'crimson',
                                    default => 'amber',
                                };
                            @endphp
                            <tr>
                                <td class="hb-mono" style="font-weight: 700;">{{ $row['code'] }}</td>
                                <td style="font-weight: 600;">{{ $row['name'] }}</td>
                                <td><span class="hb-pill hb-tone-slate">{{ strtoupper((string) $row['type']) }}</span></td>
                                <td><span class="hb-pill hb-tone-{{ $condTone }}">{{ ucfirst((string) $row['condition']) }}</span></td>
                                <td class="hb-text-right hb-num" style="font-weight: 700;">{{ number_format((int) $row['qty']) }}</td>
                                <td class="hb-text-right hb-num">{{ $row['current_deposit_etb'] }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 700;">ETB {{ $row['value_etb'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="hb-empty">No depot empties stock recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Customer & Bottler Balances Side by Side --}}
        <div class="hb-grid-2">
            <section class="hb-panel">
                <div class="hb-panel-header">
                    <div>
                        <h2 class="hb-panel-title">Customer Empties Balances</h2>
                        <p class="hb-panel-sub">Returnable crates &amp; bottles currently out with customers</p>
                    </div>
                    <span class="hb-pill hb-tone-blue hb-num">{{ count($customerBalances) }} accounts</span>
                </div>
                <div class="hb-panel-body" style="display: flex; flex-direction: column; gap: 10px;">
                    @forelse ($customerBalances as $entry)
                        <div class="hb-subcard">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                                <span style="font-size: 0.875rem; font-weight: 700; color: var(--hb-ink);">{{ $entry['name'] }}</span>
                                <span class="hb-pill hb-tone-blue hb-num">ETB {{ $entry['balance']->totalValueEtb }}</span>
                            </div>
                            <div class="hb-num" style="font-size: 0.75rem; color: var(--hb-ink-muted);">
                                @forelse ($entry['balance']->cases as $c)
                                    <span style="margin-right: 10px;"><strong>{{ $c['empty_case_code'] }}:</strong> {{ $c['complete_cases'] }} cases</span>
                                @empty
                                    <span>0 complete cases</span>
                                @endforelse
                            </div>
                        </div>
                    @empty
                        <div class="hb-empty" style="padding: 20px 8px;">No customer empties balances recorded yet.</div>
                    @endforelse
                </div>
            </section>

            <section class="hb-panel">
                <div class="hb-panel-header">
                    <div>
                        <h2 class="hb-panel-title">Bottler Empties Balances</h2>
                        <p class="hb-panel-sub">Returnable crates &amp; bottles owed to East Africa Bottling S.C.</p>
                    </div>
                    <span class="hb-pill hb-tone-crimson hb-num">{{ count($bottlerBalances) }} accounts</span>
                </div>
                <div class="hb-panel-body" style="display: flex; flex-direction: column; gap: 10px;">
                    @forelse ($bottlerBalances as $entry)
                        <div class="hb-subcard">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                                <span style="font-size: 0.875rem; font-weight: 700; color: var(--hb-ink);">{{ $entry['name'] }}</span>
                                <span class="hb-pill hb-tone-crimson hb-num">ETB {{ $entry['balance']->totalValueEtb }}</span>
                            </div>
                            <div class="hb-num" style="font-size: 0.75rem; color: var(--hb-ink-muted);">
                                @forelse ($entry['balance']->cases as $c)
                                    <span style="margin-right: 10px;"><strong>{{ $c['empty_case_code'] }}:</strong> {{ $c['complete_cases'] }} cases</span>
                                @empty
                                    <span>0 complete cases</span>
                                @endforelse
                            </div>
                        </div>
                    @empty
                        <div class="hb-empty" style="padding: 20px 8px;">No bottler empties balances recorded yet.</div>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-filament-panels::page>
