<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
            <h2 class="text-base font-bold text-gray-900">Blocked Customers</h2>
            <table class="min-w-full text-left text-xs">
                <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                    <tr>
                        <th class="px-3 py-2">Code</th>
                        <th class="px-3 py-2">Customer</th>
                        <th class="px-3 py-2">Blocked At</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($this->blockedCustomers as $c)
                        <tr>
                            <td class="px-3 py-2 font-mono">{{ $c['code'] }}</td>
                            <td class="px-3 py-2 font-medium">{{ $c['name'] }}</td>
                            <td class="px-3 py-2 text-red-700">{{ $c['credit_blocked_at'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-3 py-4 text-center text-gray-500">No blocked customers.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
            <h2 class="text-base font-bold text-gray-900">Record Collection Receipt (Oldest Open Invoices First)</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <input type="number" wire:model="customerId" placeholder="Customer ID" class="rounded-lg border-gray-300 text-sm" />
                <select wire:model="method" class="rounded-lg border-gray-300 text-sm">
                    <option value="cash">Cash</option>
                    <option value="bank">Bank</option>
                    <option value="cheque">Cheque</option>
                </select>
                <input type="text" wire:model="amount" placeholder="Amount (ETB)" class="rounded-lg border-gray-300 text-sm" />
            </div>
            <x-filament::button wire:click="recordReceipt">Record Receipt</x-filament::button>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
            <h2 class="text-base font-bold text-gray-900">Cheque Register</h2>
            <table class="min-w-full text-left text-xs">
                <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                    <tr>
                        <th class="px-3 py-2">Cheque No</th>
                        <th class="px-3 py-2">Bank</th>
                        <th class="px-3 py-2">Amount (ETB)</th>
                        <th class="px-3 py-2">Due Date</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($this->cheques as $ch)
                        <tr>
                            <td class="px-3 py-2 font-mono">{{ $ch->cheque_no }}</td>
                            <td class="px-3 py-2">{{ $ch->bank }}</td>
                            <td class="px-3 py-2">{{ $ch->amount }}</td>
                            <td class="px-3 py-2">{{ $ch->due_date->toDateString() }}</td>
                            <td class="px-3 py-2 font-semibold">{{ $ch->status }}</td>
                            <td class="px-3 py-2 space-x-2">
                                <x-filament::button size="xs" color="success" wire:click="markChequeCleared({{ $ch->id }})">Clear</x-filament::button>
                                <x-filament::button size="xs" color="danger" wire:click="markChequeBounced({{ $ch->id }})">Bounce</x-filament::button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-4 text-center text-gray-500">No cheques recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
