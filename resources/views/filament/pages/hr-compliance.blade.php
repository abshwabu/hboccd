<x-filament-panels::page>
    @php($d = $this->complianceData)

    <div class="hb-page">
        {{-- Shortage Recoveries --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Van Cash / Stock Shortage Recoveries</h3>
                    <p class="hb-panel-sub">Approved shortage recoveries are automatically deducted in the employee's next monthly payroll run</p>
                </div>
                <span class="hb-pill hb-tone-amber hb-num">Pending: ETB {{ \App\Support\Rounding::formatMoney($d['pending_shortage_total']) }}</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Reference</th>
                            <th class="hb-text-right">Amount (ETB)</th>
                            <th>Status</th>
                            <th class="hb-text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['shortages'] as $s)
                            @php($emp = $d['employees']->get($s->employee_id))
                            @php($tone = match ($s->status) {
                                'deducted' => 'hb-tone-emerald',
                                'approved' => 'hb-tone-blue',
                                default => 'hb-tone-amber',
                            })
                            <tr>
                                <td style="font-weight: 600;">{{ $emp ? "{$emp->full_name} ({$emp->employee_no})" : "Employee #{$s->employee_id}" }}</td>
                                <td class="hb-mono">{{ $s->reference ?? "Shortage #{$s->id}" }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 600;">{{ \App\Support\Rounding::formatMoney($s->amount) }}</td>
                                <td><span class="hb-pill {{ $tone }}">{{ ucfirst((string) $s->status) }}</span></td>
                                <td class="hb-text-right">
                                    @if ($s->status === 'pending')
                                        <button type="button" wire:click="approveShortage({{ $s->id }})" class="hb-btn hb-btn-solid" style="padding: 4px 10px; font-size: 0.75rem;">
                                            Approve for Payroll
                                        </button>
                                    @else
                                        <span style="color: var(--hb-ink-muted); font-size: 0.75rem;">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="hb-empty">No shortage recovery records in this branch.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Expiring Operator & Driver Licences --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Expiring Driver &amp; Forklift Operator Licences (Next 60 Days)</h3>
                    <p class="hb-panel-sub">Renew expiring licences before dispatch &amp; forklift safety blocks take effect</p>
                </div>
                <span class="hb-pill {{ count($d['expiring_licences']) > 0 ? 'hb-tone-crimson' : 'hb-tone-emerald' }} hb-num">
                    {{ count($d['expiring_licences']) }} alert(s)
                </span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Licence Type</th>
                            <th>Licence No</th>
                            <th>Expiry Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['expiring_licences'] as $lic)
                            <tr>
                                <td style="font-weight: 600;">{{ $lic['employee_name'] ?? $lic['full_name'] ?? '—' }}</td>
                                <td>{{ $lic['licence_type'] ?? $lic['type'] ?? '—' }}</td>
                                <td class="hb-mono">{{ $lic['licence_no'] ?? '—' }}</td>
                                <td class="hb-num" style="color: var(--hb-crimson-text); font-weight: 600;">{{ $lic['expiry_date'] ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="hb-empty">No operator or driver licences expiring within the next 60 days.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
