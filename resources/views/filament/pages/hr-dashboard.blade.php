<x-filament-panels::page>
    @php($s = $this->summary)
    <div class="space-y-6">
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-xl border bg-white p-4">
                <p class="text-xs text-gray-500">Headcount by Branch</p>
                <ul class="mt-2 space-y-1 text-sm font-semibold">
                    @forelse ($s['headcount_by_branch'] as $b)
                        <li>{{ $b['name'] }} ({{ $b['code'] }}): {{ $b['headcount'] }}</li>
                    @empty
                        <li class="text-gray-400">No active employees</li>
                    @endforelse
                </ul>
            </div>
            <div class="rounded-xl border bg-white p-4">
                <p class="text-xs text-gray-500">Expiring Licences (30 days)</p>
                <p class="mt-2 text-2xl font-bold text-amber-700">{{ count($s['expiring_licences']) }}</p>
            </div>
            <div class="rounded-xl border bg-white p-4">
                <p class="text-xs text-gray-500">Pending Leave Requests</p>
                <p class="mt-2 text-2xl font-bold text-red-700">{{ $s['pending_leave_count'] }}</p>
            </div>
        </div>

        <div class="rounded-xl border bg-white p-4 space-y-2">
            <h2 class="text-sm font-bold text-gray-900">Recent Payroll Runs</h2>
            <table class="min-w-full text-left text-xs">
                <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                    <tr>
                        <th class="px-3 py-2">Run No</th>
                        <th class="px-3 py-2">Period</th>
                        <th class="px-3 py-2">Pay Date</th>
                        <th class="px-3 py-2">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($s['recent_runs'] as $run)
                        <tr>
                            <td class="px-3 py-2 font-mono">{{ $run->run_no }}</td>
                            <td class="px-3 py-2">{{ $run->period }}</td>
                            <td class="px-3 py-2">{{ $run->pay_date->toDateString() }}</td>
                            <td class="px-3 py-2 font-semibold">{{ $run->status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-4 text-center text-gray-500">No payroll runs yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
