<x-filament-panels::page>
    @php
        $groupedCards = collect($cards)->groupBy('group');
    @endphp

    <div class="hb-page">
        {{-- Enterprise Hero Header --}}
        <div class="hb-hero">
            <div class="hb-hero-main">
                <div class="hb-hero-eyebrow">
                    <span class="hb-live-dot" aria-hidden="true"></span>
                    <span>Official Coca-Cola Distributor · {{ $branchName }}</span>
                </div>
                <h2 class="hb-hero-title">Haji Buno OCCD Command Center</h2>
                <p class="hb-hero-sub">
                    Live distribution operations, depot stock, fleet readiness, and financial controls for {{ $todayLabel }}.
                </p>
            </div>

            <div class="hb-hero-actions">
                <a href="{{ url('/admin/cashier-pos') }}" class="hb-btn hb-btn-primary">
                    <x-filament::icon icon="heroicon-o-calculator" />
                    <span>Open Cashier POS</span>
                </a>
                <a href="{{ url('/admin/owner-dashboard') }}" class="hb-btn hb-btn-ghost">
                    <x-filament::icon icon="heroicon-o-presentation-chart-line" />
                    <span>Executive View</span>
                </a>
            </div>
        </div>

        {{-- Live Operational KPI Strip --}}
        <div class="hb-grid-4">
            @foreach ($kpis as $kpi)
                <div class="hb-kpi">
                    <div class="hb-kpi-head">
                        <span class="hb-kpi-label">{{ $kpi['label'] }}</span>
                        <span class="hb-icon-box hb-tone-{{ $kpi['tone'] }}">
                            <x-filament::icon :icon="$kpi['icon']" />
                        </span>
                    </div>
                    <div class="hb-kpi-value hb-num">
                        {{ $kpi['value'] }}
                        @if (! empty($kpi['unit']))
                            <span style="font-size: 0.75rem; font-weight: 500; color: var(--hb-ink-muted);">{{ $kpi['unit'] }}</span>
                        @endif
                    </div>
                    <div class="hb-kpi-foot">
                        <span>{{ $kpi['meta_label'] }}</span>
                        <strong class="hb-num">{{ $kpi['meta_value'] }}</strong>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Categorized Enterprise Workspaces --}}
        @foreach ($groupedCards as $groupName => $items)
            <section>
                <div class="hb-section-head">
                    <h3 class="hb-section-title">
                        <span class="hb-section-dot" aria-hidden="true"></span>
                        <span>{{ $groupName }}</span>
                    </h3>
                    <span class="hb-pill hb-tone-slate">{{ $items->count() }} modules</span>
                </div>

                <div class="hb-grid-3">
                    @foreach ($items as $card)
                        <a href="{{ $card['url'] }}" class="hb-action-card">
                            <div class="hb-action-top">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span class="hb-icon-box hb-tone-{{ $card['tone'] ?? 'crimson' }}">
                                        <x-filament::icon :icon="$card['icon'] ?? 'heroicon-o-squares-2x2'" />
                                    </span>
                                    <span class="hb-pill hb-tone-{{ $card['tone'] ?? 'crimson' }}">
                                        {{ $card['badge'] }}
                                    </span>
                                </div>
                                <span class="hb-action-arrow">
                                    <span>Open</span>
                                    <span aria-hidden="true">&rarr;</span>
                                </span>
                            </div>

                            <div>
                                <h4 class="hb-action-title">{{ $card['title'] }}</h4>
                                <div class="hb-action-stat hb-num" style="margin-top: 4px;">{{ $card['stat'] }}</div>
                            </div>

                            <p class="hb-action-desc">{{ $card['desc'] }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
