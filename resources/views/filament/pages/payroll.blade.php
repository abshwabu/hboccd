<x-filament-panels::page>
    @php($d = $this->payrollData)

    <div class="hb-page">
        {{-- 3 Summary KPI Cards --}}
        <div class="hb-grid-3">
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Active Payroll Staff</span>
                    <span class="hb-icon-box hb-tone-blue">
                        <x-filament::icon icon="heroicon-o-users" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">{{ \App\Support\Rounding::formatInt($d['active_staff_count']) }}</div>
                <div class="hb-kpi-sub">Active &amp; on-leave employees in branch</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Monthly Base Payroll</span>
                    <span class="hb-icon-box hb-tone-emerald">
                        <x-filament::icon icon="heroicon-o-banknotes" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($d['monthly_base_total']) }}</div>
                <div class="hb-kpi-sub">Before allowances, tax &amp; deductions</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Monthly Reminder Schedule</span>
                    <span class="hb-icon-box {{ $reminderEnabled ? 'hb-tone-amber' : 'hb-tone-slate' }}">
                        <x-filament::icon icon="heroicon-o-bell-alert" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="font-size: 1.15rem;">
                    {{ $reminderEnabled ? "Day {$reminderDay} @ {$reminderTime}" : 'Paused' }}
                </div>
                <div class="hb-kpi-sub">Notifies Owner, Manager &amp; Finance automatically</div>
            </div>
        </div>

        {{-- Monthly Automatic Reminder Settings --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">Automatic Monthly Payroll Reminder</h2>
                <p class="hb-toolbar-sub">Set the day of month &amp; time (EAT) to automatically remind Finance and Owner/Manager every month until payroll is posted</p>
            </div>
            <div class="hb-toolbar-controls">
                <label class="hb-field" style="cursor: pointer;">
                    <input type="checkbox" wire:model="reminderEnabled" @disabled(! $d['can_configure_reminder']) class="rounded" />
                    <span>Enabled</span>
                </label>
                <div class="hb-field">
                    <label for="rem-day">Day of Month</label>
                    <select id="rem-day" wire:model="reminderDay" @disabled(! $d['can_configure_reminder']) class="hb-input">
                        @for ($day = 1; $day <= 28; $day++)
                            <option value="{{ $day }}">Day {{ $day }}</option>
                        @endfor
                    </select>
                </div>
                <div class="hb-field">
                    <label for="rem-time">Time (EAT)</label>
                    <input id="rem-time" type="time" wire:model="reminderTime" @disabled(! $d['can_configure_reminder']) class="hb-input hb-num" />
                </div>
                @if ($d['can_configure_reminder'])
                    <button type="button" wire:click="saveReminderSchedule" class="hb-btn hb-btn-solid">
                        Save Schedule
                    </button>
                    <button type="button" wire:click="sendReminderNow" class="hb-btn hb-btn-outline">
                        Send Reminder Now
                    </button>
                @endif
            </div>
        </div>

        {{-- Payroll Runs History & Workflow --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Payroll Runs (Linked to Finance GL &amp; Bank Statement)</h3>
                    <p class="hb-panel-sub">Calculate → Approve → Post to Finance (automatically posts Account 6040 Payroll Expense, 1021 Bank, and 2300 Payroll Liabilities)</p>
                </div>
                <span class="hb-pill hb-tone-slate hb-num">{{ $d['runs']->count() }} run(s)</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>Run #</th>
                            <th>Period</th>
                            <th>Pay Date</th>
                            <th class="hb-text-right">Staff</th>
                            <th class="hb-text-right">Gross (ETB)</th>
                            <th class="hb-text-right">Tax + Pension (ETB)</th>
                            <th class="hb-text-right">Net Pay (ETB)</th>
                            <th>Status</th>
                            <th class="hb-text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['runs'] as $run)
                            @php($t = $run->totals ?? [])
                            @php($taxAndPen = (float) ($t['income_tax'] ?? 0) + (float) ($t['pension_employee'] ?? 0) + (float) ($t['pension_employer'] ?? 0))
                            @php($statusTone = match ($run->status) {
                                'posted' => 'hb-tone-emerald',
                                'approved' => 'hb-tone-blue',
                                'calculated' => 'hb-tone-amber',
                                default => 'hb-tone-slate',
                            })
                            <tr style="{{ $selectedRunId === $run->id ? 'background: var(--hb-surface-subtle);' : '' }}">
                                <td class="hb-mono" style="font-weight: 700;">{{ $run->run_no }}</td>
                                <td class="hb-num">{{ $run->period }}</td>
                                <td class="hb-num">{{ $run->pay_date?->toDateString() }}</td>
                                <td class="hb-text-right hb-num">{{ $run->payslips_count }}</td>
                                <td class="hb-text-right hb-num">{{ \App\Support\Rounding::formatMoney($t['gross'] ?? 0) }}</td>
                                <td class="hb-text-right hb-num">{{ \App\Support\Rounding::formatMoney($taxAndPen) }}</td>
                                <td class="hb-text-right hb-num" style="font-weight: 700; color: var(--hb-emerald-text);">
                                    {{ \App\Support\Rounding::formatMoney($t['net'] ?? 0) }}
                                </td>
                                <td><span class="hb-pill {{ $statusTone }}">{{ ucfirst((string) $run->status) }}</span></td>
                                <td class="hb-text-right" style="white-space: nowrap;">
                                    <button type="button" wire:click="selectRun({{ $run->id }})" class="hb-btn hb-btn-outline" style="padding: 4px 10px; font-size: 0.75rem;">
                                        Payslips
                                    </button>
                                    @if ($run->status === 'calculated')
                                        <button type="button" wire:click="approveRun({{ $run->id }})" class="hb-btn hb-btn-solid" style="padding: 4px 10px; font-size: 0.75rem;">
                                            Approve
                                        </button>
                                    @elseif ($run->status === 'approved')
                                        <button type="button" wire:click="postRun({{ $run->id }})" class="hb-btn hb-btn-solid" style="padding: 4px 10px; font-size: 0.75rem;">
                                            Post to Finance
                                        </button>
                                    @endif
                                    <button type="button" wire:click="exportRunCsv({{ $run->id }})" class="hb-btn hb-btn-outline" style="padding: 4px 10px; font-size: 0.75rem;">
                                        CSV
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="hb-empty">No payroll runs yet. Click "Calculate Monthly Payroll" above to start.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Selected Run Detailed Payslips --}}
        @if ($d['selected_run'] !== null)
            <div class="hb-panel">
                <div class="hb-panel-header">
                    <div>
                        <h3 class="hb-panel-title">Employee Payslips — {{ $d['selected_run']->run_no }} ({{ $d['selected_run']->period }})</h3>
                        <p class="hb-panel-sub">Detailed per-employee gross, Ethiopian income tax, pension, deductions, and net transfer</p>
                    </div>
                    <button type="button" wire:click="exportRunCsv({{ $d['selected_run']->id }})" class="hb-btn hb-btn-outline" style="padding: 6px 12px; font-size: 0.75rem;">
                        Export Bank Transfer CSV
                    </button>
                </div>

                <div class="hb-table-wrap">
                    <table class="hb-table">
                        <thead>
                            <tr>
                                <th>Emp #</th>
                                <th>Employee</th>
                                <th>Department</th>
                                <th>Bank Ref</th>
                                <th class="hb-text-right">Gross</th>
                                <th class="hb-text-right">Income Tax</th>
                                <th class="hb-text-right">Emp Pension</th>
                                <th class="hb-text-right">Deductions</th>
                                <th class="hb-text-right">Net Pay (ETB)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($d['payslips'] as $slip)
                                @php($ded = (float) $slip['loans_deducted'] + (float) $slip['shortages_deducted'])
                                <tr>
                                    <td class="hb-mono" style="font-weight: 700;">{{ $slip['employee_no'] }}</td>
                                    <td style="font-weight: 600;">{{ $slip['full_name'] }}</td>
                                    <td>{{ $slip['department'] }}</td>
                                    <td class="hb-mono" style="color: var(--hb-ink-muted);">{{ $slip['bank_account_ref'] }}</td>
                                    <td class="hb-text-right hb-num">{{ \App\Support\Rounding::formatMoney($slip['gross']) }}</td>
                                    <td class="hb-text-right hb-num">{{ \App\Support\Rounding::formatMoney($slip['income_tax']) }}</td>
                                    <td class="hb-text-right hb-num">{{ \App\Support\Rounding::formatMoney($slip['pension_employee']) }}</td>
                                    <td class="hb-text-right hb-num">{{ \App\Support\Rounding::formatMoney($ded) }}</td>
                                    <td class="hb-text-right hb-num" style="font-weight: 700; color: var(--hb-emerald-text);">
                                        {{ \App\Support\Rounding::formatMoney($slip['net']) }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="hb-empty">No payslips found for this run.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
