<x-filament-panels::page>
    @php
        $report = $this->report;
        $totalFleetCost = collect($report['vehicles'])
            ->sum(static fn (array $v): float => (float) str_replace(',', '', (string) $v['total_cost']));
        $totalKm = collect($report['vehicles'])
            ->sum(static fn (array $v): float => (float) str_replace(',', '', (string) $v['distance_km']));
        $totalLitres = collect($report['vehicles'])
            ->sum(static fn (array $v): float => (float) str_replace(',', '', (string) $v['litres']));
    @endphp

    <div class="hb-page">
        {{-- Interactive Month Filter Bar --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">Fleet Cost &amp; Channel Economics</h2>
                <p class="hb-toolbar-sub hb-num">
                    Depot vs Van vs Delivery cost per case &amp; fuel efficiency for {{ $report['period'] }}
                </p>
            </div>

            <div class="hb-toolbar-controls">
                <div class="hb-field">
                    <label for="fleet-period">Reporting Month</label>
                    <input id="fleet-period" type="month" wire:model.live="period" class="hb-input hb-num" />
                </div>
                <span class="hb-pill hb-tone-blue hb-num">
                    {{ count($report['vehicles']) }} vehicles · {{ number_format($totalKm, 0) }} km · {{ number_format($totalLitres, 1) }} L
                </span>
            </div>
        </div>

        {{-- Plain-English Fleet Guide --}}
        <div class="hb-guide-banner">
            <div class="hb-guide-banner-left">
                <x-filament::icon icon="heroicon-o-information-circle" />
                <div>
                    <p class="hb-guide-title">How to read Fleet Costs</p>
                    <p class="hb-guide-text">
                        <strong>Cost / Case</strong> shows how much fuel and vehicle upkeep it costs to deliver one case of drinks (lower is better).
                        <strong>L/100km</strong> tracks fuel efficiency — green (&le; 18) is efficient, amber (19–28) is moderate, and red (&gt; 28) may mean the vehicle needs a check-up.
                    </p>
                </div>
            </div>
            <a href="{{ url('/admin/fleet-operations') }}" class="hb-pill hb-tone-blue" style="text-decoration: none; padding: 7px 12px;">
                Open Fleet Operations &rarr;
            </a>
        </div>

        {{-- Channel Economics (Depot vs Van vs Delivery) --}}
        <section>
            <div class="hb-section-head">
                <h3 class="hb-section-title">
                    <span class="hb-section-dot" aria-hidden="true"></span>
                    <span>Channel Economics ({{ $report['period'] }})</span>
                </h3>
                @if ($totalFleetCost > 0)
                    <span class="hb-pill hb-tone-slate hb-num">Total Fleet: ETB {{ number_format($totalFleetCost, 2) }}</span>
                @endif
            </div>

            @if (count($report['channels']) > 0)
                <div class="hb-grid-3">
                    @foreach ($report['channels'] as $channel => $metrics)
                        @php
                            $channelTone = match (strtolower((string) $channel)) {
                                'depot' => 'crimson',
                                'van' => 'blue',
                                'delivery' => 'amber',
                                default => 'slate',
                            };
                            $channelIcon = match (strtolower((string) $channel)) {
                                'depot' => 'heroicon-o-building-storefront',
                                'van' => 'heroicon-o-truck',
                                'delivery' => 'heroicon-o-paper-airplane',
                                default => 'heroicon-o-chart-bar',
                            };
                        @endphp
                        <div class="hb-kpi">
                            <div class="hb-kpi-head">
                                <span class="hb-pill hb-tone-{{ $channelTone }}">{{ strtoupper((string) $channel) }}</span>
                                <span class="hb-icon-box hb-tone-{{ $channelTone }}">
                                    <x-filament::icon :icon="$channelIcon" />
                                </span>
                            </div>
                            <div>
                                <div class="hb-kpi-label" style="margin-bottom: 4px;">Cost per Case</div>
                                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($metrics['cost_per_case']) }}</div>
                            </div>
                            <div class="hb-kpi-foot">
                                <span>Vehicle Cost: <strong class="hb-num">ETB {{ \App\Support\Rounding::formatMoney($metrics['vehicle_cost']) }}</strong></span>
                                <span>Cases: <strong class="hb-num">{{ number_format((int) $metrics['cases_delivered']) }}</strong></span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="hb-panel">
                    <div class="hb-empty">
                        Select a branch in the top bar to view channel cost economics for {{ $report['period'] }}.
                    </div>
                </div>
            @endif
        </section>

        {{-- Monthly Vehicle Cost & Fuel Efficiency Table --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Monthly Vehicle Cost &amp; Fuel Efficiency</h3>
                    <p class="hb-panel-sub">Per-vehicle distance, fuel consumption (L/100km), total operating cost, and cost per delivered case</p>
                </div>
                <span class="hb-pill hb-tone-slate hb-num">{{ $report['period'] }}</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Vehicle Plate</th>
                            <th class="hb-text-right">Distance</th>
                            <th class="hb-text-right">Fuel Used</th>
                            <th class="hb-text-right">Efficiency</th>
                            <th class="hb-text-right">Total Cost</th>
                            <th class="hb-text-right">Cost / Case</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['vehicles'] as $row)
                            @php
                                $lPer100 = (float) $row['litres_per_100km'];
                                $effTone = $lPer100 <= 0 ? 'slate' : ($lPer100 <= 18 ? 'emerald' : ($lPer100 <= 28 ? 'amber' : 'crimson'));
                            @endphp
                            <tr>
                                <td>
                                    <span class="hb-mono" style="font-weight: 700;">{{ $row['plate'] }}</span>
                                </td>
                                <td class="hb-text-right hb-num">{{ $row['distance_km'] }} km</td>
                                <td class="hb-text-right hb-num">{{ $row['litres'] }} L</td>
                                <td class="hb-text-right">
                                    <span class="hb-pill hb-tone-{{ $effTone }} hb-num">
                                        {{ $row['litres_per_100km'] }} L/100km
                                    </span>
                                </td>
                                <td class="hb-text-right hb-num" style="font-weight: 600;">ETB {{ \App\Support\Rounding::formatMoney($row['total_cost']) }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 700; color: var(--hb-crimson-text);">
                                    ETB {{ \App\Support\Rounding::formatMoney($row['cost_per_case']) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="hb-empty">No vehicle cost rows for {{ $report['period'] }}.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
