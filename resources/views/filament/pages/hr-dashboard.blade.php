<x-filament-panels::page>
    @php
        $s = $this->summary;
        $totalHeadcount = collect($s['headcount_by_branch'])->sum('headcount');
        $expiringCount = count($s['expiring_licences']);
        $pendingLeave = (int) $s['pending_leave_count'];
    @endphp

    <div class="hb-page">
        {{-- Plain-English Guidance Strip --}}
        <div class="hb-guide-banner {{ ($expiringCount > 0 || $pendingLeave > 0) ? 'is-amber' : '' }}">
            <div class="hb-guide-banner-left">
                <x-filament::icon icon="heroicon-o-information-circle" />
                <div>
                    <p class="hb-guide-title">Daily HR Checklist</p>
                    <p class="hb-guide-text">
                        @if ($expiringCount > 0 || $pendingLeave > 0)
                            You have <strong>{{ $expiringCount }}</strong> driver/operator licence(s) expiring within 30 days and <strong>{{ $pendingLeave }}</strong> leave request(s) waiting for approval.
                        @else
                            Everything looks up to date — no licences expiring in the next 30 days and no pending leave requests.
                        @endif
                    </p>
                </div>
            </div>
            <a href="{{ url('/admin') }}" class="hb-pill hb-tone-slate" style="text-decoration: none; padding: 7px 12px;">
                &larr; Back to Main Dashboard
            </a>
        </div>

        {{-- Top KPI Cards --}}
        <div class="hb-grid-3">
            {{-- Headcount by Branch --}}
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Active Workforce</span>
                    <span class="hb-icon-box hb-tone-blue">
                        <x-filament::icon icon="heroicon-o-users" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">
                    {{ number_format($totalHeadcount) }}
                    <span style="font-size: 0.75rem; font-weight: 500; color: var(--hb-ink-muted);">employees</span>
                </div>
                <div style="display: flex; flex-direction: column; gap: 8px; padding-top: 8px; border-top: 1px solid var(--hb-border);">
                    @forelse ($s['headcount_by_branch'] as $b)
                        @php
                            $share = $totalHeadcount > 0 ? round(($b['headcount'] / $totalHeadcount) * 100) : 0;
                        @endphp
                        <div style="display: flex; flex-direction: column; gap: 4px;">
                            <div style="display: flex; justify-content: space-between; font-size: 0.75rem;">
                                <span style="color: var(--hb-ink-secondary); font-weight: 600;">
                                    {{ $b['name'] }} <span class="hb-mono" style="color: var(--hb-ink-muted);">({{ $b['code'] }})</span>
                                </span>
                                <strong class="hb-num" style="color: var(--hb-ink);">{{ $b['headcount'] }}</strong>
                            </div>
                            <div class="hb-progress-track">
                                <div class="hb-progress-fill hb-fill-blue" style="width: {{ $share }}%;"></div>
                            </div>
                        </div>
                    @empty
                        <span style="font-size: 0.75rem; color: var(--hb-ink-muted);">No active employees</span>
                    @endforelse
                </div>
            </div>

            {{-- Expiring Operator Licences --}}
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Expiring Licences (30 Days)</span>
                    <span class="hb-icon-box {{ $expiringCount > 0 ? 'hb-tone-amber' : 'hb-tone-emerald' }}">
                        <x-filament::icon icon="heroicon-o-identification" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">{{ number_format($expiringCount) }}</div>
                <div class="hb-kpi-foot">
                    <span>Driver &amp; operator compliance</span>
                    <span class="hb-pill {{ $expiringCount > 0 ? 'hb-tone-amber' : 'hb-tone-emerald' }}">
                        {{ $expiringCount > 0 ? 'Renewal Due' : 'All Clear' }}
                    </span>
                </div>
            </div>

            {{-- Pending Leave Requests --}}
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Pending Leave Requests</span>
                    <span class="hb-icon-box {{ $pendingLeave > 0 ? 'hb-tone-crimson' : 'hb-tone-emerald' }}">
                        <x-filament::icon icon="heroicon-o-calendar-days" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">{{ number_format($pendingLeave) }}</div>
                <div class="hb-kpi-foot">
                    <span>Awaiting supervisor action</span>
                    <span class="hb-pill {{ $pendingLeave > 0 ? 'hb-tone-crimson' : 'hb-tone-emerald' }}">
                        {{ $pendingLeave > 0 ? 'Action Needed' : 'Up to Date' }}
                    </span>
                </div>
            </div>
        </div>

        {{-- Recent Payroll Runs --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h2 class="hb-panel-title">Recent Payroll Runs</h2>
                    <p class="hb-panel-sub">Latest monthly payroll cycles across branches</p>
                </div>
                <span class="hb-pill hb-tone-slate">{{ count($s['recent_runs']) }} runs</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Run No</th>
                            <th>Period</th>
                            <th>Pay Date</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($s['recent_runs'] as $run)
                            @php
                                $runTone = match (strtolower((string) $run->status)) {
                                    'paid', 'posted', 'approved', 'completed' => 'emerald',
                                    'draft', 'pending' => 'amber',
                                    'cancelled', 'rejected' => 'crimson',
                                    default => 'slate',
                                };
                            @endphp
                            <tr>
                                <td class="hb-mono" style="font-weight: 600;">{{ $run->run_no }}</td>
                                <td class="hb-num">{{ $run->period }}</td>
                                <td class="hb-num" style="color: var(--hb-ink-secondary);">{{ $run->pay_date->toDateString() }}</td>
                                <td>
                                    <span class="hb-pill hb-tone-{{ $runTone }}">
                                        <span class="hb-pill-dot" aria-hidden="true"></span>
                                        {{ ucfirst((string) $run->status) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="hb-empty">No payroll runs yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
