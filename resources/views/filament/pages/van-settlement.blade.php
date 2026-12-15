<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <label class="block text-sm font-semibold text-gray-700">Select Trip</label>
            <select wire:model.live="selectedTripId" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                <option value="">-- Choose a van trip --</option>
                @foreach ($this->availableTrips() as $t)
                    <option value="{{ $t['id'] }}">
                        {{ $t['trip_no'] }} — {{ $t['vehicle'] }} ({{ $t['trip_date'] }}) [{{ $t['status'] }}]
                    </option>
                @endforeach
            </select>
        </div>

        @if ($this->breakdown)
            @php
                $trip = $this->breakdown['trip'];
                $expected = $this->breakdown['expected'];
            @endphp

            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-4">
                <h2 class="text-base font-bold text-gray-900">1. Derived Sold Quantity per SKU (Decision D13)</h2>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-xs">
                        <thead class="border-b bg-gray-50 font-semibold text-gray-600">
                            <tr>
                                <th class="px-3 py-2">SKU</th>
                                <th class="px-3 py-2">Opening</th>
                                <th class="px-3 py-2">+ Top-ups</th>
                                <th class="px-3 py-2">- Mid-day Ret</th>
                                <th class="px-3 py-2">- Breakage</th>
                                <th class="px-3 py-2">- Return Count</th>
                                <th class="px-3 py-2">= Derived Sold</th>
                                <th class="px-3 py-2">Van Price (incl. VAT)</th>
                                <th class="px-3 py-2">Line Sales (ETB)</th>
                                <th class="px-3 py-2">Line Deposit (ETB)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            @foreach ($expected['sold_by_sku'] as $row)
                                <tr>
                                    <td class="px-3 py-2 font-medium">{{ $row['product_code'] }}</td>
                                    <td class="px-3 py-2">{{ $row['opening_units'] }}</td>
                                    <td class="px-3 py-2">{{ $row['topup_units'] }}</td>
                                    <td class="px-3 py-2">{{ $row['midday_return_units'] }}</td>
                                    <td class="px-3 py-2">{{ $row['breakage_units'] }}</td>
                                    <td class="px-3 py-2">{{ $row['counted_on_return_units'] }}</td>
                                    <td class="px-3 py-2 font-bold">{{ $row['sold_units'] }}</td>
                                    <td class="px-3 py-2">{{ $row['van_price_incl_vat'] }}</td>
                                    <td class="px-3 py-2 font-semibold">{{ $row['line_sales_value'] }}</td>
                                    <td class="px-3 py-2">{{ $row['line_deposit_value'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <h2 class="text-base font-bold text-gray-900 pt-2">2. Cash Settlement Formula (ETB)</h2>
                <dl class="grid grid-cols-2 gap-2 text-sm sm:grid-cols-3">
                    <div class="rounded-lg bg-gray-50 p-3">
                        <dt class="text-xs text-gray-500">Sales Value (incl. VAT)</dt>
                        <dd class="font-bold">+ {{ $expected['sales_value'] }}</dd>
                    </div>
                    <div class="rounded-lg bg-gray-50 p-3">
                        <dt class="text-xs text-gray-500">Deposit on Sold Returnables</dt>
                        <dd class="font-bold">+ {{ $expected['deposit_on_sold'] }}</dd>
                    </div>
                    <div class="rounded-lg bg-gray-50 p-3">
                        <dt class="text-xs text-gray-500">Empties Credit (Counted)</dt>
                        <dd class="font-bold text-red-700">- {{ $expected['empties_credit'] }}</dd>
                    </div>
                    <div class="rounded-lg bg-gray-50 p-3">
                        <dt class="text-xs text-gray-500">Declared Credit Sales (Net)</dt>
                        <dd class="font-bold text-red-700">- {{ $expected['declared_credit_net'] }}</dd>
                    </div>
                    <div class="rounded-lg bg-gray-50 p-3">
                        <dt class="text-xs text-gray-500">Collections of Old Debts</dt>
                        <dd class="font-bold">+ {{ $expected['collections_of_old_debts'] }}</dd>
                    </div>
                    <div class="rounded-lg bg-gray-50 p-3">
                        <dt class="text-xs text-gray-500">Approved Expenses</dt>
                        <dd class="font-bold text-red-700">- {{ $expected['approved_expenses'] }}</dd>
                    </div>
                </dl>

                <div class="rounded-lg bg-red-50 border border-red-200 p-4 flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase text-red-700">Expected Cash</p>
                        <p class="text-2xl font-extrabold text-red-900">{{ $expected['expected_cash'] }} ETB</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase text-gray-600">Expected Bank Deposits</p>
                        <p class="text-lg font-bold text-gray-900">{{ $expected['expected_bank'] }} ETB</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase text-gray-600">Informational Empties Variance</p>
                        <p class="text-sm font-semibold text-gray-800">
                            Expected {{ $expected['informational_empties']['expected_empties_cases'] }} cases vs
                            Counted {{ $expected['informational_empties']['counted_good_empties_cases'] }}
                            (Var: {{ $expected['informational_empties']['empties_variance_cases'] }})
                        </p>
                    </div>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
                    <h2 class="text-base font-bold text-gray-900">3. Declare Credit Sale (Paper Invoice)</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-700">Account Customer</label>
                            <select wire:model="declCustomerId" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                                <option value="">-- Customer --</option>
                                @foreach ($this->customersOptions as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700">Product</label>
                            <select wire:model="declProductId" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                                <option value="">-- SKU --</option>
                                @foreach ($this->productsOptions as $id => $code)
                                    <option value="{{ $id }}">{{ $code }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700">Cases Sold</label>
                            <input type="number" min="1" wire:model="declQtyCases" class="mt-1 w-full rounded-lg border-gray-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700">Good Empty Cases Returned</label>
                            <input type="number" min="0" wire:model="declReturnedEmptyCases" class="mt-1 w-full rounded-lg border-gray-300 text-sm" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-gray-700">Supporting Paper Invoice No</label>
                            <input type="text" wire:model="declSupportingInvoiceNo" class="mt-1 w-full rounded-lg border-gray-300 text-sm" />
                        </div>
                    </div>
                    <x-filament::button wire:click="addCreditDeclaration" color="gray">
                        Add Credit Sale Declaration
                    </x-filament::button>
                </div>

                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm space-y-3">
                    <h2 class="text-base font-bold text-gray-900">4. Variance Review &amp; Sign-Off (SoD Rule 8)</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-gray-700">Counted Cash (ETB)</label>
                            <input type="text" wire:model="countedCash" class="mt-1 w-full rounded-lg border-gray-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700">Counted Bank (ETB)</label>
                            <input type="text" wire:model="countedBank" class="mt-1 w-full rounded-lg border-gray-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700">Collections of Old Debts (ETB)</label>
                            <input type="text" wire:model.live="collectionsOfOldDebts" class="mt-1 w-full rounded-lg border-gray-300 text-sm" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-700">Storekeeper Sign-Off</label>
                            <select wire:model="storekeeperId" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                                <option value="">-- Storekeeper --</option>
                                @foreach ($this->usersOptions as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-gray-700">Supervisor Co-Sign (required if variance &gt; tolerance)</label>
                            <select wire:model="supervisorId" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                                <option value="">-- None --</option>
                                @foreach ($this->usersOptions as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <x-filament::button wire:click="settleTrip" color="primary">
                        Post &amp; Sign Settlement
                    </x-filament::button>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
