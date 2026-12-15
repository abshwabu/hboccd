<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-bold text-gray-900">Accounts Due for Periodic Review</h2>
                <div class="flex items-center gap-2 text-xs">
                    <label class="font-medium text-gray-600">Next Review Date:</label>
                    <input type="date" wire:model="nextReviewDate" class="rounded-lg border-gray-300 text-xs" />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-xs">
                    <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                        <tr>
                            <th class="px-3 py-2">Code</th>
                            <th class="px-3 py-2">Customer</th>
                            <th class="px-3 py-2">Credit Limit (ETB)</th>
                            <th class="px-3 py-2">Terms (Days)</th>
                            <th class="px-3 py-2">Due Review Date</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($this->dueAccounts as $acct)
                            <tr>
                                <td class="px-3 py-2 font-mono">{{ $acct['code'] }}</td>
                                <td class="px-3 py-2 font-medium">{{ $acct['name'] }}</td>
                                <td class="px-3 py-2">{{ $acct['credit_limit'] }}</td>
                                <td class="px-3 py-2">{{ $acct['terms_days'] }}</td>
                                <td class="px-3 py-2">{{ $acct['next_review_date'] ?? 'Not set' }}</td>
                                <td class="px-3 py-2">
                                    {{ $acct['credit_blocked_at'] ? 'Blocked' : 'Active' }}
                                </td>
                                <td class="px-3 py-2">
                                    <x-filament::button size="xs" wire:click="markReviewed({{ $acct['customer_id'] }})">
                                        Complete Review
                                    </x-filament::button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-3 py-4 text-center text-gray-500">No accounts currently due for review.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
            <h2 class="text-base font-bold text-gray-900">Pending Credit Exceptions</h2>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-xs">
                    <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                        <tr>
                            <th class="px-3 py-2">ID</th>
                            <th class="px-3 py-2">Customer ID</th>
                            <th class="px-3 py-2">Reason</th>
                            <th class="px-3 py-2">Expires At</th>
                            <th class="px-3 py-2">Single Use</th>
                            <th class="px-3 py-2">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @forelse ($this->pendingExceptions as $ex)
                            <tr>
                                <td class="px-3 py-2">#{{ $ex->id }}</td>
                                <td class="px-3 py-2">{{ $ex->customer_id }}</td>
                                <td class="px-3 py-2">{{ $ex->reason }}</td>
                                <td class="px-3 py-2">{{ $ex->expires_at->toDateTimeString() }}</td>
                                <td class="px-3 py-2">{{ $ex->single_use ? 'Yes' : 'No' }}</td>
                                <td class="px-3 py-2">
                                    <x-filament::button size="xs" color="primary" wire:click="approveException({{ $ex->id }})">
                                        Approve
                                    </x-filament::button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-3 py-4 text-center text-gray-500">No pending credit exceptions.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
