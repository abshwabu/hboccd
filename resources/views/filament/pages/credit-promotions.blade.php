<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
            <h2 class="text-base font-bold text-gray-900">Create Promotion (Non-Stacking)</h2>
            <div class="grid gap-3 sm:grid-cols-4">
                <input type="text" wire:model="name" placeholder="Promotion name" class="rounded-lg border-gray-300 text-sm" />
                <select wire:model="ruleType" class="rounded-lg border-gray-300 text-sm">
                    <option value="percent_discount">Percent Discount</option>
                    <option value="free_cases">Free Cases (Buy N Get 1)</option>
                    <option value="fixed_price">Fixed Price (Pre-VAT)</option>
                </select>
                <input type="text" wire:model="paramValue" placeholder="Percent / Buy N / Fixed ETB" class="rounded-lg border-gray-300 text-sm" />
                <input type="number" wire:model="priority" placeholder="Priority" class="rounded-lg border-gray-300 text-sm" />
            </div>
            <x-filament::button wire:click="createPromotion">Create Promotion</x-filament::button>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
            <h2 class="text-base font-bold text-gray-900">Configured Promotions</h2>
            <table class="min-w-full text-left text-xs">
                <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                    <tr>
                        <th class="px-3 py-2">Name</th>
                        <th class="px-3 py-2">Rule</th>
                        <th class="px-3 py-2">Priority</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($this->promotions as $p)
                        <tr>
                            <td class="px-3 py-2 font-medium">{{ $p->name }}</td>
                            <td class="px-3 py-2">{{ $p->rule_type }}</td>
                            <td class="px-3 py-2">{{ $p->priority }}</td>
                            <td class="px-3 py-2 font-semibold">{{ $p->status }}</td>
                            <td class="px-3 py-2">
                                <x-filament::button size="xs" color="gray" wire:click="toggleStatus({{ $p->id }})">
                                    Toggle Active/Paused
                                </x-filament::button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-4 text-center text-gray-500">No promotions configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
