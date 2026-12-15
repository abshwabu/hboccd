<x-filament-panels::page>
    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
        <h2 class="text-base font-bold text-gray-900">Customer Returns Workflow (CUS-07)</h2>
        <table class="min-w-full text-left text-xs">
            <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                <tr>
                    <th class="px-3 py-2">Return No</th>
                    <th class="px-3 py-2">Reason</th>
                    <th class="px-3 py-2">Credit (ETB)</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Decision</th>
                    <th class="px-3 py-2">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($this->returns as $ret)
                    <tr>
                        <td class="px-3 py-2 font-mono">{{ $ret->return_no }}</td>
                        <td class="px-3 py-2">{{ $ret->reason }}</td>
                        <td class="px-3 py-2">{{ $ret->credit_amount }}</td>
                        <td class="px-3 py-2 font-semibold">{{ $ret->status }}</td>
                        <td class="px-3 py-2">{{ $ret->decision ?? '-' }}</td>
                        <td class="px-3 py-2 space-x-2">
                            @if ($ret->status === 'requested')
                                <x-filament::button size="xs" wire:click="approveReturn({{ $ret->id }})">Approve</x-filament::button>
                            @endif
                            @if ($ret->status === 'decided')
                                <x-filament::button size="xs" color="success" wire:click="issueCredit({{ $ret->id }}, 'invoice_balance')">Credit Invoice</x-filament::button>
                                <x-filament::button size="xs" color="gray" wire:click="issueCredit({{ $ret->id }}, 'prepaid')">Credit Prepaid</x-filament::button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-3 py-4 text-center text-gray-500">No customer returns found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
