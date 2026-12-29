<x-filament-panels::page>
    @php($d = $this->pageData)

    <div class="hb-page">
        {{-- 2 KPI Cards --}}
        <div class="hb-grid-3">
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Pending Leave Approvals</span>
                    <span class="hb-icon-box {{ $d['pending_leave_count'] > 0 ? 'hb-tone-amber' : 'hb-tone-emerald' }}">
                        <x-filament::icon icon="heroicon-o-calendar-days" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">{{ \App\Support\Rounding::formatInt($d['pending_leave_count']) }}</div>
                <div class="hb-kpi-sub">Awaiting manager approval</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Present Today</span>
                    <span class="hb-icon-box hb-tone-blue">
                        <x-filament::icon icon="heroicon-o-clock" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">{{ \App\Support\Rounding::formatInt($d['present_today']) }}</div>
                <div class="hb-kpi-sub">Staff logged present / late / half-day today</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Recent Attendance Logs</span>
                    <span class="hb-icon-box hb-tone-slate">
                        <x-filament::icon icon="heroicon-o-clipboard-document-check" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">{{ \App\Support\Rounding::formatInt($d['attendance']->count()) }}</div>
                <div class="hb-kpi-sub">Latest 40 daily entries</div>
            </div>
        </div>

        {{-- Leave Requests Table --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Leave Requests</h3>
                    <p class="hb-panel-sub">Review, approve, or reject employee leave requests</p>
                </div>
                <span class="hb-pill hb-tone-slate hb-num">{{ $d['leave_requests']->count() }} request(s)</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Leave Type</th>
                            <th>Period</th>
                            <th class="hb-text-right">Days</th>
                            <th>Reason</th>
                            <th>Status</th>
                            <th class="hb-text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['leave_requests'] as $req)
                            @php($emp = $d['employees']->get($req->employee_id))
                            @php($tone = match ($req->status) {
                                'approved' => 'hb-tone-emerald',
                                'rejected' => 'hb-tone-crimson',
                                default => 'hb-tone-amber',
                            })
                            <tr>
                                <td style="font-weight: 600;">{{ $emp ? "{$emp->full_name} ({$emp->employee_no})" : "Employee #{$req->employee_id}" }}</td>
                                <td>{{ $d['leave_types'][$req->leave_type_id] ?? "Type #{$req->leave_type_id}" }}</td>
                                <td class="hb-num">{{ $req->start_date?->toDateString() }} → {{ $req->end_date?->toDateString() }}</td>
                                <td class="hb-text-right hb-num">{{ $req->days }}</td>
                                <td style="color: var(--hb-ink-secondary);">{{ $req->reason ?? '—' }}</td>
                                <td><span class="hb-pill {{ $tone }}">{{ ucfirst((string) $req->status) }}</span></td>
                                <td class="hb-text-right" style="white-space: nowrap;">
                                    @if ($req->status === 'pending')
                                        <button type="button" wire:click="approveLeave({{ $req->id }})" class="hb-btn hb-btn-solid" style="padding: 4px 10px; font-size: 0.75rem;">
                                            Approve
                                        </button>
                                        <button type="button" wire:click="rejectLeave({{ $req->id }})" class="hb-btn hb-btn-outline" style="padding: 4px 10px; font-size: 0.75rem;">
                                            Reject
                                        </button>
                                    @else
                                        <span style="color: var(--hb-ink-muted); font-size: 0.75rem;">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="hb-empty">No leave requests submitted yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Attendance Log Table --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Daily Attendance Log</h3>
                    <p class="hb-panel-sub">Most recent attendance records used during monthly payroll verification</p>
                </div>
                <span class="hb-pill hb-tone-slate hb-num">{{ $d['attendance']->count() }} record(s)</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Employee</th>
                            <th>Status</th>
                            <th class="hb-text-right">Hours</th>
                            <th>Source</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['attendance'] as $att)
                            @php($emp = $d['employees']->get($att->employee_id))
                            @php($tone = match ($att->status) {
                                'present' => 'hb-tone-emerald',
                                'absent' => 'hb-tone-crimson',
                                default => 'hb-tone-amber',
                            })
                            <tr>
                                <td class="hb-num" style="white-space: nowrap;">{{ $att->date?->toDateString() }}</td>
                                <td style="font-weight: 600;">{{ $emp ? "{$emp->full_name} ({$emp->employee_no})" : "Employee #{$att->employee_id}" }}</td>
                                <td><span class="hb-pill {{ $tone }}">{{ ucfirst(str_replace('_', ' ', (string) $att->status)) }}</span></td>
                                <td class="hb-text-right hb-num">{{ $att->hours }}</td>
                                <td style="color: var(--hb-ink-muted);">{{ ucfirst((string) $att->source) }}</td>
                                <td style="color: var(--hb-ink-secondary);">{{ $att->notes ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="hb-empty">No attendance records logged yet. Click "Record Attendance" above to add one.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
