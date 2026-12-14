<x-filament-panels::page>
    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
        <h2 class="mb-3 text-base font-semibold">Unconfirmed Bank Payments Awaiting Statement Verification</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="border-b text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2 pr-4">Payment #</th>
                        <th class="py-2 pr-4">Invoice #</th>
                        <th class="py-2 pr-4">Transaction Ref</th>
                        <th class="py-2 pr-4">Amount</th>
                        <th class="py-2 pr-4">Received</th>
                        <th class="py-2 pr-4">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($pendingPayments as $pay)
                        <tr>
                            <td class="py-2 pr-4 font-semibold">{{ $pay->payment_no }}</td>
                            <td class="py-2 pr-4">{{ $pay->invoice?->invoice_no ?? '—' }}</td>
                            <td class="py-2 pr-4 font-mono">{{ $pay->transaction_ref }}</td>
                            <td class="py-2 pr-4 font-bold">{{ $pay->amount }} ETB</td>
                            <td class="py-2 pr-4">{{ $pay->created_at?->toDateTimeString() }}</td>
                            <td class="py-2 pr-4">
                                <x-filament::button
                                    size="sm"
                                    color="success"
                                    wire:click="confirmPayment({{ $pay->id }})"
                                >
                                    Confirm Against Statement
                                </x-filament::button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-4 text-center text-gray-500">No unconfirmed bank payments in queue.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
