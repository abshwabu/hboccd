<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
            <h2 class="text-base font-bold text-gray-900">Configure Event Account Mapping</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <input type="text" wire:model="eventKey" placeholder="Event key (e.g. GoodsReceiptPosted)" class="rounded-lg border-gray-300 text-sm" />
                <select wire:model="debitAccountId" class="rounded-lg border-gray-300 text-sm">
                    <option value="">-- Debit Account --</option>
                    @foreach ($this->accountsOptions as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
                <select wire:model="creditAccountId" class="rounded-lg border-gray-300 text-sm">
                    <option value="">-- Credit Account --</option>
                    @foreach ($this->accountsOptions as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <x-filament::button wire:click="saveMapping">Save Mapping</x-filament::button>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
            <h2 class="text-base font-bold text-gray-900">Active Account Mappings</h2>
            <table class="min-w-full text-left text-xs">
                <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                    <tr>
                        <th class="px-3 py-2">Event Key</th>
                        <th class="px-3 py-2">Branch ID</th>
                        <th class="px-3 py-2">Debit Account ID</th>
                        <th class="px-3 py-2">Credit Account ID</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($this->mappings as $m)
                        <tr>
                            <td class="px-3 py-2 font-mono">{{ $m->event_key }}</td>
                            <td class="px-3 py-2">{{ $m->branch_id ?? 'Global' }}</td>
                            <td class="px-3 py-2">{{ $m->debit_account_id }}</td>
                            <td class="px-3 py-2">{{ $m->credit_account_id }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-4 text-center text-gray-500">Using default chart mappings.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
