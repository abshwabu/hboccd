<x-filament-panels::page>
    <div class="hb-page">
        {{-- Branch Read-Only Guard --}}
        @if ($branchId <= 0)
            <div class="hb-guide-banner is-amber">
                <div class="hb-guide-banner-left">
                    <x-filament::icon icon="heroicon-o-exclamation-triangle" />
                    <div>
                        <p class="hb-guide-title">Select a Branch to Start Selling</p>
                        <p class="hb-guide-text">
                            You are currently in Consolidated (Read-Only) mode. Use the branch switcher in the top-right corner to pick your depot branch before ringing up a sale.
                        </p>
                    </div>
                </div>
            </div>
        @endif

        {{-- Sale Completed Banner --}}
        @if ($completedSale !== null)
            <div class="hb-panel" style="border-color: var(--hb-emerald-border);">
                <div class="hb-panel-header" style="background: var(--hb-emerald-bg);">
                    <div>
                        <h3 class="hb-panel-title" style="color: var(--hb-emerald-text);">
                            Sale Completed — {{ $completedSale['invoice_no'] }}
                        </h3>
                        <p class="hb-panel-sub hb-num">
                            Order {{ $completedSale['order_no'] }} · Payment {{ $completedSale['payment_no'] }}
                            ({{ strtoupper($completedSale['payment_method']) }} · {{ strtoupper($completedSale['payment_status']) }})
                        </p>
                    </div>
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        <a href="{{ url('/admin/sales-invoices') }}" class="hb-pill hb-tone-slate" style="text-decoration: none; padding: 8px 14px;">
                            View Invoice &rarr;
                        </a>
                        <button type="button" wire:click="startNewSale" class="hb-btn hb-btn-primary" style="border: 1px solid var(--hb-emerald-border);">
                            Start Next Sale
                        </button>
                    </div>
                </div>
                <div class="hb-panel-body">
                    <div class="hb-grid-3">
                        <div class="hb-subcard">
                            <span class="hb-kpi-label">Net Invoice Due</span>
                            <div class="hb-kpi-value hb-num">ETB {{ \App\Support\Rounding::formatMoney($completedSale['net_due']) }}</div>
                        </div>
                        <div class="hb-subcard">
                            <span class="hb-kpi-label">Amount Recorded</span>
                            <div class="hb-kpi-value hb-num" style="color: var(--hb-emerald-text);">ETB {{ \App\Support\Rounding::formatMoney($completedSale['amount_paid']) }}</div>
                        </div>
                        <div class="hb-subcard">
                            <span class="hb-kpi-label">FS #</span>
                            <div class="hb-kpi-value hb-mono" style="font-size: 1.125rem;">{{ $completedSale['fs_number'] ?? 'Not entered' }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- 3-Step Visual Stepper --}}
        <div class="hb-pos-stepper" role="tablist" aria-label="POS Checkout Steps">
            <button
                type="button"
                wire:click="goToStep(1)"
                class="hb-pos-step {{ $step === 1 ? 'is-active' : ($step > 1 ? 'is-done' : '') }}"
            >
                <span class="hb-pos-step-badge">{{ $step > 1 ? '✓' : '1' }}</span>
                <div>
                    <div style="font-size: 0.8125rem; font-weight: 700; color: var(--hb-ink);">1. Select Products</div>
                    <div class="hb-num" style="font-size: 0.72rem; color: var(--hb-ink-muted);">
                        {{ $cartTotals['total_cases'] }} case(s) in cart
                    </div>
                </div>
            </button>

            <button
                type="button"
                wire:click="goToStep(2)"
                @disabled(count($cartItems) === 0)
                class="hb-pos-step {{ $step === 2 ? 'is-active' : ($step > 2 ? 'is-done' : '') }}"
            >
                <span class="hb-pos-step-badge">{{ $step > 2 ? '✓' : '2' }}</span>
                <div>
                    <div style="font-size: 0.8125rem; font-weight: 700; color: var(--hb-ink);">2. Select Customer</div>
                    <div style="font-size: 0.72rem; color: var(--hb-ink-muted);">
                        @if ($customerType === 'registered' && $customerCheck)
                            {{ $customerCheck['name'] }}
                        @elseif ($customerType === 'walk_in' && trim($walkInIdNumber) !== '')
                            Walk-in ({{ $walkInIdNumber }})
                        @else
                            Registered or Walk-in
                        @endif
                    </div>
                </div>
            </button>

            <button
                type="button"
                wire:click="goToStep(3)"
                @disabled(count($cartItems) === 0)
                class="hb-pos-step {{ $step === 3 ? 'is-active' : '' }}"
            >
                <span class="hb-pos-step-badge">3</span>
                <div>
                    <div style="font-size: 0.8125rem; font-weight: 700; color: var(--hb-ink);">3. Payment</div>
                    <div class="hb-num" style="font-size: 0.72rem; color: var(--hb-ink-muted);">
                        ETB {{ \App\Support\Rounding::formatMoney($cartTotals['net_due']) }} due
                    </div>
                </div>
            </button>
        </div>

        {{-- Main 2-Column POS Workspace --}}
        <div class="hb-pos-layout">
            {{-- LEFT COLUMN: Active Step Content --}}
            <div>
                {{-- STEP 1: SELECT PRODUCTS --}}
                @if ($step === 1)
                    <div class="hb-panel">
                        <div class="hb-panel-header">
                            <div>
                                <h2 class="hb-panel-title">Step 1 — Pick Products</h2>
                                <p class="hb-panel-sub">Tap "+ Add" on each Coca-Cola drink the customer wants, then continue to Customer Selection.</p>
                            </div>
                            <span class="hb-pill hb-tone-crimson hb-num">{{ count($products) }} SKUs</span>
                        </div>

                        <div class="hb-panel-body" style="display: flex; flex-direction: column; gap: 16px;">
                            {{-- Search & Quick Filter --}}
                            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                                <div class="hb-search-input-wrap" style="flex: 1 1 240px;">
                                    <span class="hb-search-icon" aria-hidden="true">
                                        <x-filament::icon icon="heroicon-o-magnifying-glass" />
                                    </span>
                                    <input
                                        id="barcode-search"
                                        type="text"
                                        wire:model.live.debounce.250ms="barcodeQuery"
                                        autofocus
                                        placeholder="Search product name, SKU, brand, or scan barcode..."
                                        class="hb-search-input"
                                    />
                                </div>
                                <div class="hb-chip-row">
                                    <button type="button" wire:click="$set('stockFilter', 'all')" class="hb-chip {{ $stockFilter === 'all' ? 'is-active' : '' }}">All</button>
                                    <button type="button" wire:click="$set('stockFilter', 'in_stock')" class="hb-chip {{ $stockFilter === 'in_stock' ? 'is-active' : '' }}">In Stock</button>
                                    <button type="button" wire:click="$set('stockFilter', 'returnable')" class="hb-chip {{ $stockFilter === 'returnable' ? 'is-active' : '' }}">RGB Returnable</button>
                                </div>
                            </div>

                            {{-- Product Cards Grid --}}
                            <div class="hb-pos-products-grid">
                                @forelse ($products as $product)
                                    @php
                                        $qtyInCart = (int) ($cart[$product['id']] ?? 0);
                                        $stockTone = $product['available_cases'] > 20 ? 'emerald' : ($product['available_cases'] > 0 ? 'amber' : 'crimson');
                                    @endphp
                                    <div class="hb-pos-product {{ $qtyInCart > 0 ? 'is-selected' : '' }}">
                                        <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 8px;">
                                            <div>
                                                <div class="hb-mono" style="font-size: 0.7rem; color: var(--hb-ink-muted);">{{ $product['code'] }}</div>
                                                <div style="font-size: 0.9rem; font-weight: 700; color: var(--hb-ink); margin-top: 2px;">{{ $product['name'] }}</div>
                                                <div style="font-size: 0.75rem; color: var(--hb-ink-muted); margin-top: 2px;">
                                                    {{ $product['pack_size'] }} · {{ $product['units_per_case'] }} u/cs
                                                </div>
                                            </div>
                                            @if ($product['is_returnable'])
                                                <span class="hb-pill hb-tone-blue">RGB</span>
                                            @endif
                                        </div>

                                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding-top: 8px; border-top: 1px solid var(--hb-border);">
                                            <div>
                                                <div class="hb-num" style="font-size: 0.9375rem; font-weight: 700; color: var(--hb-ink);">
                                                    {{ $product['price_incl_vat'] !== null ? 'ETB '.\App\Support\Rounding::formatMoney($product['price_incl_vat']) : 'Price at checkout' }}
                                                </div>
                                                <span class="hb-pill hb-tone-{{ $stockTone }} hb-num" style="margin-top: 4px;">
                                                    {{ $product['available_cases'] }} cs @if ($product['available_loose'] > 0) + {{ $product['available_loose'] }} u @endif
                                                </span>
                                            </div>

                                            @if ($qtyInCart > 0)
                                                <div class="hb-pos-qty-bar">
                                                    <button type="button" wire:click="decrementCart({{ $product['id'] }})" class="hb-pos-qty-btn" aria-label="Decrease quantity">&minus;</button>
                                                    <input
                                                        type="number"
                                                        min="0"
                                                        max="{{ $product['available_cases'] }}"
                                                        value="{{ $qtyInCart }}"
                                                        wire:change="setCartQty({{ $product['id'] }}, $event.target.value)"
                                                        class="hb-pos-qty-input hb-num"
                                                        aria-label="Cases"
                                                    />
                                                    <button
                                                        type="button"
                                                        wire:click="addToCart({{ $product['id'] }})"
                                                        @disabled($qtyInCart >= $product['available_cases'])
                                                        class="hb-pos-qty-btn"
                                                        style="{{ $qtyInCart >= $product['available_cases'] ? 'opacity: 0.45; cursor: not-allowed;' : '' }}"
                                                        aria-label="Increase quantity"
                                                    >+</button>
                                                </div>
                                            @elseif ($product['available_cases'] > 0)
                                                <button
                                                    type="button"
                                                    wire:click="addToCart({{ $product['id'] }})"
                                                    class="hb-btn"
                                                    style="background: var(--hb-crimson); color: #ffffff; padding: 7px 14px;"
                                                >
                                                    + Add
                                                </button>
                                            @else
                                                <button
                                                    type="button"
                                                    disabled
                                                    class="hb-btn"
                                                    style="background: var(--hb-surface-subtle); color: var(--hb-ink-muted); border-color: var(--hb-border); padding: 7px 14px; opacity: 0.6; cursor: not-allowed;"
                                                >
                                                    Out of Stock
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <div class="hb-empty" style="grid-column: 1 / -1;">
                                        No matching products found. Try clearing the search or filter.
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                @endif

                {{-- STEP 2: SELECT CUSTOMER --}}
                @if ($step === 2)
                    <div class="hb-panel">
                        <div class="hb-panel-header">
                            <div>
                                <h2 class="hb-panel-title">Step 2 — Select Customer</h2>
                                <p class="hb-panel-sub">Pick a registered shop/account or enter a walk-in customer ID to continue to payment.</p>
                            </div>
                            <div class="hb-segmented" role="group" aria-label="Customer Type">
                                <button
                                    type="button"
                                    wire:click="$set('customerType', 'registered')"
                                    class="hb-segmented-btn {{ $customerType === 'registered' ? 'is-active' : '' }}"
                                >
                                    Registered Account
                                </button>
                                <button
                                    type="button"
                                    wire:click="$set('customerType', 'walk_in')"
                                    class="hb-segmented-btn {{ $customerType === 'walk_in' ? 'is-active' : '' }}"
                                >
                                    Walk-in Customer
                                </button>
                            </div>
                        </div>

                        <div class="hb-panel-body" style="display: flex; flex-direction: column; gap: 16px;">
                            @if ($customerType === 'registered')
                                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                                    <div class="hb-search-input-wrap" style="flex: 1 1 240px;">
                                        <span class="hb-search-icon" aria-hidden="true">
                                            <x-filament::icon icon="heroicon-o-magnifying-glass" />
                                        </span>
                                        <input
                                            type="text"
                                            wire:model.live.debounce.250ms="customerSearch"
                                            placeholder="Search customer name, code, phone, or TIN number..."
                                            class="hb-search-input"
                                        />
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="mountAction('quickAddCustomer')"
                                        class="hb-btn hb-btn-solid"
                                        style="white-space: nowrap;"
                                    >
                                        <x-filament::icon icon="heroicon-o-user-plus" />
                                        Quick Add Customer
                                    </button>
                                </div>

                                @if ($customerCheck !== null)
                                    @php($emptiesCasesRaw = $customerCheck['empties_balance']['cases'] ?? 0)
                                    @php($emptiesCasesCount = is_array($emptiesCasesRaw) ? (int) array_sum($emptiesCasesRaw) : (int) $emptiesCasesRaw)
                                    <div class="hb-guide-banner {{ ! $customerCheck['credit_allowed'] ? 'is-amber' : '' }}">
                                        <div class="hb-guide-banner-left">
                                            <x-filament::icon icon="heroicon-o-user-circle" />
                                            <div>
                                                <p class="hb-guide-title">
                                                    Selected: {{ $customerCheck['name'] }} ({{ $customerCheck['code'] }})
                                                </p>
                                                <p class="hb-guide-text hb-num">
                                                    Credit Limit: <strong>ETB {{ \App\Support\Rounding::formatMoney($customerCheck['credit_limit']) }}</strong> ·
                                                    Open Exposure: <strong>ETB {{ \App\Support\Rounding::formatMoney($customerCheck['open_exposure']) }}</strong> ·
                                                    Empties Held: <strong>{{ $emptiesCasesCount }} cases</strong>
                                                    @if (! $customerCheck['credit_allowed'])
                                                        — <span>{{ $customerCheck['credit_reason'] }}</span>
                                                    @endif
                                                </p>
                                            </div>
                                        </div>
                                        <span class="hb-pill {{ $customerCheck['credit_allowed'] ? 'hb-tone-emerald' : 'hb-tone-amber' }}">
                                            {{ $customerCheck['credit_allowed'] ? 'Credit OK' : 'Cash / Bank Only' }}
                                        </span>
                                    </div>
                                @endif

                                <div style="display: flex; flex-direction: column; gap: 8px; max-height: 380px; overflow-y: auto;">
                                    @forelse ($customers as $cust)
                                        <button
                                            type="button"
                                            wire:click="selectCustomer({{ $cust->id }})"
                                            class="hb-pos-customer-card {{ $selectedCustomerId === (int) $cust->id ? 'is-active' : '' }}"
                                        >
                                            <div>
                                                <div style="font-size: 0.875rem; font-weight: 700; color: var(--hb-ink);">{{ $cust->name }}</div>
                                                <div class="hb-num" style="font-size: 0.75rem; color: var(--hb-ink-muted);">
                                                    {{ $cust->code }}
                                                    @if ($cust->phone) · {{ $cust->phone }} @endif
                                                    @if ($cust->license_no) · TIN {{ $cust->license_no }} @endif
                                                </div>
                                            </div>
                                            <div style="text-align: right;">
                                                <span class="hb-pill {{ $selectedCustomerId === (int) $cust->id ? 'hb-tone-crimson' : 'hb-tone-slate' }} hb-num">
                                                    {{ $selectedCustomerId === (int) $cust->id ? 'Selected ✓' : 'Limit ETB '.\App\Support\Rounding::formatMoney($cust->credit_limit) }}
                                                </span>
                                            </div>
                                        </button>
                                    @empty
                                        <div class="hb-empty">
                                            No registered customers found. Switch to <strong>Walk-in Customer</strong> above or register a customer first.
                                        </div>
                                    @endforelse
                                </div>
                            @else
                                <div class="hb-grid-2">
                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        <label for="pos-walkin-name" style="font-size: 0.8125rem; font-weight: 600; color: var(--hb-ink-secondary);">
                                            Walk-in Customer Name (Optional)
                                        </label>
                                        <input
                                            id="pos-walkin-name"
                                            type="text"
                                            wire:model.live="walkInName"
                                            placeholder="e.g. Abebe Tesfaye"
                                            class="hb-input"
                                            style="height: 40px;"
                                        />
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        <label for="pos-walkin-id" style="font-size: 0.8125rem; font-weight: 600; color: var(--hb-ink-secondary);">
                                            ID Number <span style="color: var(--hb-crimson);">*</span>
                                        </label>
                                        <input
                                            id="pos-walkin-id"
                                            type="text"
                                            wire:model.live="walkInIdNumber"
                                            placeholder="Kebele ID / National ID / Licence"
                                            class="hb-input"
                                            style="height: 40px;"
                                        />
                                    </div>
                                </div>
                                <p style="margin: 0; font-size: 0.78125rem; color: var(--hb-ink-muted);">
                                    Depot policy requires an ID number for walk-in sales. Walk-in customers pay by Cash or Bank Transfer (no credit).
                                </p>
                            @endif

                            <div style="display: flex; justify-content: space-between; gap: 12px; padding-top: 12px; border-top: 1px solid var(--hb-border);">
                                <button type="button" wire:click="goToStep(1)" class="hb-btn" style="background: var(--hb-surface-subtle); color: var(--hb-ink); border-color: var(--hb-border-strong);">
                                    &larr; Back to Products
                                </button>
                                <button type="button" wire:click="goToStep(3)" class="hb-btn" style="background: var(--hb-crimson); color: #ffffff;">
                                    Continue to Payment &rarr;
                                </button>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- STEP 3: PAYMENT --}}
                @if ($step === 3)
                    <div class="hb-panel">
                        <div class="hb-panel-header">
                            <div>
                                <h2 class="hb-panel-title">Step 3 — Payment &amp; Complete Sale</h2>
                                <p class="hb-panel-sub">Choose payment method, enter FS # if printing a fiscal receipt, and record payment.</p>
                            </div>
                            <span class="hb-pill hb-tone-emerald hb-num">Net Due: ETB {{ \App\Support\Rounding::formatMoney($cartTotals['net_due']) }}</span>
                        </div>

                        <div class="hb-panel-body" style="display: flex; flex-direction: column; gap: 18px;">
                            {{-- Payment Method Cards --}}
                            <div>
                                <div style="font-size: 0.8125rem; font-weight: 700; color: var(--hb-ink-secondary); margin-bottom: 8px;">
                                    Payment Method (No Mobile Money)
                                </div>
                                <div class="hb-pos-method-grid">
                                    @foreach ([
                                        ['value' => 'cash', 'label' => 'Cash', 'sub' => 'Instant confirmation'],
                                        ['value' => 'bank', 'label' => 'Bank Transfer', 'sub' => 'Requires bank & ref'],
                                        ['value' => 'cheque', 'label' => 'Cheque', 'sub' => 'Approved accounts'],
                                        ['value' => 'prepaid', 'label' => 'Prepaid Balance', 'sub' => 'Use account credit'],
                                        ['value' => 'credit', 'label' => 'Credit', 'sub' => 'Within credit limit'],
                                    ] as $m)
                                        <button
                                            type="button"
                                            wire:click="$set('paymentMethod', '{{ $m['value'] }}')"
                                            class="hb-pos-method-card {{ $paymentMethod === $m['value'] ? 'is-active' : '' }}"
                                        >
                                            <span style="font-size: 0.875rem; font-weight: 700;">{{ $m['label'] }}</span>
                                            <span style="font-size: 0.72rem; color: var(--hb-ink-muted);">{{ $m['sub'] }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Bank Details (only when Bank Transfer selected) --}}
                            @if ($paymentMethod === 'bank')
                                <div class="hb-grid-2">
                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        <label for="pos-bank-account" style="font-size: 0.8125rem; font-weight: 600; color: var(--hb-ink-secondary);">
                                            Bank Account <span style="color: var(--hb-crimson);">*</span>
                                        </label>
                                        <select id="pos-bank-account" wire:model.live="bankAccountId" class="hb-input" style="height: 40px;">
                                            <option value="">Select bank account...</option>
                                            @foreach ($bankAccounts as $acct)
                                                <option value="{{ $acct->id }}">{{ $acct->account_name }} ({{ $acct->account_no }})</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        <label for="pos-tx-ref" style="font-size: 0.8125rem; font-weight: 600; color: var(--hb-ink-secondary);">
                                            Bank Transaction Ref <span style="color: var(--hb-crimson);">*</span>
                                        </label>
                                        <input id="pos-tx-ref" type="text" wire:model.live="transactionRef" placeholder="e.g. FT2612345678" class="hb-input" style="height: 40px;" />
                                    </div>
                                </div>

                                <div class="hb-subcard" style="gap: 8px;">
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                                        <label for="pos-bank-receipt" style="font-size: 0.8125rem; font-weight: 600; color: var(--hb-ink-secondary);">
                                            Bank Receipt Picture <span style="font-weight: 400; color: var(--hb-ink-muted);">(Optional — JPG, PNG, WEBP, or PDF up to 5MB)</span>
                                        </label>
                                        @if ($bankReceiptPhoto)
                                            <button
                                                type="button"
                                                wire:click="$set('bankReceiptPhoto', null)"
                                                style="border: none; background: transparent; color: var(--hb-crimson-text); font-size: 0.75rem; font-weight: 600; cursor: pointer;"
                                            >
                                                Remove
                                            </button>
                                        @endif
                                    </div>

                                    <input
                                        id="pos-bank-receipt"
                                        type="file"
                                        wire:model="bankReceiptPhoto"
                                        accept="image/jpeg,image/png,image/webp,application/pdf"
                                        style="font-size: 0.8125rem; color: var(--hb-ink-secondary);"
                                    />

                                    <div wire:loading wire:target="bankReceiptPhoto" style="font-size: 0.75rem; color: var(--hb-ink-muted);">
                                        Uploading receipt picture...
                                    </div>

                                    @if ($bankReceiptPhoto && method_exists($bankReceiptPhoto, 'getClientOriginalName'))
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <span class="hb-pill hb-tone-emerald">
                                                Attached: {{ $bankReceiptPhoto->getClientOriginalName() }}
                                            </span>
                                        </div>
                                    @endif

                                    @error('bankReceiptPhoto')
                                        <span style="font-size: 0.75rem; color: var(--hb-crimson-text);">{{ $message }}</span>
                                    @enderror
                                </div>
                            @endif

                            {{-- Amount, Empties Credit, FS # --}}
                            <div class="hb-grid-3">
                                <div style="display: flex; flex-direction: column; gap: 6px;">
                                    <label for="pos-amount" style="font-size: 0.8125rem; font-weight: 600; color: var(--hb-ink-secondary);">
                                        Amount Paid (ETB) <span style="color: var(--hb-crimson);">*</span>
                                    </label>
                                    <input id="pos-amount" type="number" step="0.01" wire:model.live="amountPaid" class="hb-input hb-num" style="height: 40px; font-weight: 700;" />
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 6px;">
                                    <label for="pos-empties" style="font-size: 0.8125rem; font-weight: 600; color: var(--hb-ink-secondary);">
                                        Empties Credit (ETB)
                                    </label>
                                    <input id="pos-empties" type="number" step="0.01" min="0" wire:model.live.debounce.300ms="emptiesCreditEtb" class="hb-input hb-num" style="height: 40px;" />
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 6px;">
                                    <label for="pos-fs" style="font-size: 0.8125rem; font-weight: 600; color: var(--hb-ink-secondary);">
                                        FS # (Fiscal Receipt)
                                    </label>
                                    <input id="pos-fs" type="text" wire:model.live="fsNumber" placeholder="Optional" class="hb-input hb-mono" style="height: 40px;" />
                                </div>
                            </div>

                            <div style="display: flex; flex-direction: column; gap: 6px;">
                                <label for="pos-notes" style="font-size: 0.8125rem; font-weight: 600; color: var(--hb-ink-secondary);">
                                    Notes (Optional)
                                </label>
                                <input id="pos-notes" type="text" wire:model.live="orderNotes" placeholder="Delivery note, collector name, or counter remark..." class="hb-input" style="height: 40px;" />
                            </div>

                            <div style="display: flex; justify-content: space-between; gap: 12px; padding-top: 12px; border-top: 1px solid var(--hb-border);">
                                <button type="button" wire:click="goToStep(2)" class="hb-btn" style="background: var(--hb-surface-subtle); color: var(--hb-ink); border-color: var(--hb-border-strong);">
                                    &larr; Back to Customer
                                </button>
                                <button
                                    type="button"
                                    wire:click="completeSale"
                                    wire:loading.attr="disabled"
                                    class="hb-btn"
                                    style="background: #047857; color: #ffffff; padding: 10px 20px;"
                                >
                                    <x-filament::icon icon="heroicon-o-check-circle" />
                                    <span wire:loading.remove wire:target="completeSale">Complete Sale &amp; Record Payment</span>
                                    <span wire:loading wire:target="completeSale">Processing...</span>
                                </button>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            {{-- RIGHT COLUMN: Live Order Cart Summary --}}
            <div class="hb-panel hb-pos-cart">
                <div class="hb-panel-header">
                    <div>
                        <h3 class="hb-panel-title">Order Cart</h3>
                        <p class="hb-panel-sub hb-num">{{ $cartTotals['total_cases'] }} case(s) selected</p>
                    </div>
                    @if (count($cartItems) > 0)
                        <button type="button" wire:click="clearCart" style="border: none; background: transparent; color: var(--hb-crimson-text); font-size: 0.75rem; font-weight: 600; cursor: pointer;">
                            Clear
                        </button>
                    @endif
                </div>

                <div class="hb-panel-body" style="display: flex; flex-direction: column; gap: 14px;">
                    @forelse ($cartItems as $item)
                        <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; padding-bottom: 10px; border-bottom: 1px solid var(--hb-border);">
                            <div style="min-width: 0;">
                                <div style="font-size: 0.8125rem; font-weight: 700; color: var(--hb-ink);">{{ $item['name'] }}</div>
                                <div class="hb-num" style="font-size: 0.72rem; color: var(--hb-ink-muted);">
                                    {{ $item['qty_cases'] }} cs × ETB {{ \App\Support\Rounding::formatMoney($item['unit_price_incl_vat']) }}
                                </div>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
                                <strong class="hb-num" style="font-size: 0.8125rem; color: var(--hb-ink);">ETB {{ \App\Support\Rounding::formatMoney($item['line_total']) }}</strong>
                                <button type="button" wire:click="removeFromCart({{ $item['id'] }})" style="border: none; background: transparent; color: var(--hb-ink-muted); cursor: pointer; font-size: 0.85rem;" title="Remove">&times;</button>
                            </div>
                        </div>
                    @empty
                        <div class="hb-empty" style="padding: 20px 8px;">
                            Your cart is empty. Select products on the left to begin a sale.
                        </div>
                    @endforelse

                    {{-- Financial Totals --}}
                    <div style="display: flex; flex-direction: column; gap: 6px; font-size: 0.8125rem;">
                        <div style="display: flex; justify-content: space-between; color: var(--hb-ink-secondary);">
                            <span>Full Goods (Incl. VAT)</span>
                            <span class="hb-num">ETB {{ \App\Support\Rounding::formatMoney($cartTotals['goods_incl_vat']) }}</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; color: var(--hb-ink-secondary);">
                            <span>Returnable Deposits</span>
                            <span class="hb-num">ETB {{ \App\Support\Rounding::formatMoney($cartTotals['deposit_total']) }}</span>
                        </div>
                        @if ((float) $cartTotals['empties_credit'] > 0)
                            <div style="display: flex; justify-content: space-between; color: var(--hb-emerald-text);">
                                <span>Empties Credit</span>
                                <span class="hb-num">- ETB {{ \App\Support\Rounding::formatMoney($cartTotals['empties_credit']) }}</span>
                            </div>
                        @endif
                        <div style="display: flex; justify-content: space-between; padding-top: 10px; margin-top: 4px; border-top: 1px solid var(--hb-border); font-size: 1rem; font-weight: 700; color: var(--hb-ink);">
                            <span>Net Due</span>
                            <span class="hb-num">ETB {{ \App\Support\Rounding::formatMoney($cartTotals['net_due']) }}</span>
                        </div>
                    </div>

                    {{-- Primary Next-Step CTA inside Cart --}}
                    @if ($step === 1)
                        <button
                            type="button"
                            wire:click="goToStep(2)"
                            @disabled(count($cartItems) === 0)
                            class="hb-btn"
                            style="width: 100%; justify-content: center; background: var(--hb-crimson); color: #ffffff; opacity: {{ count($cartItems) === 0 ? '0.5' : '1' }};"
                        >
                            Continue to Customer &rarr;
                        </button>
                    @elseif ($step === 2)
                        <button
                            type="button"
                            wire:click="goToStep(3)"
                            class="hb-btn"
                            style="width: 100%; justify-content: center; background: var(--hb-crimson); color: #ffffff;"
                        >
                            Continue to Payment &rarr;
                        </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- Collapsible Recent Depot Invoices & Paid-But-Uncollected Orders --}}
        <details class="hb-details">
            <summary>
                <span style="display: inline-flex; align-items: center; gap: 10px;">
                    <span class="hb-icon-box hb-tone-slate" style="width: 28px; height: 28px; border-radius: 8px;">
                        <x-filament::icon icon="heroicon-o-document-text" />
                    </span>
                    <span>Recent Depot Invoices ({{ $invoices->count() }}) &amp; Uncollected Paid Orders ({{ count($uncollected) }})</span>
                </span>
                <span class="hb-pill hb-tone-slate">Click to expand</span>
            </summary>
            <div class="hb-details-body" style="padding-top: 16px; display: flex; flex-direction: column; gap: 16px;">
                <div class="hb-table-wrap">
                    <table class="hb-table">
                        <thead>
                            <tr>
                                <th>Invoice #</th>
                                <th>FS #</th>
                                <th>Status</th>
                                <th class="hb-text-right">Full Goods</th>
                                <th class="hb-text-right">Deposit</th>
                                <th class="hb-text-right">Empties Credit</th>
                                <th class="hb-text-right">Net Due</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($invoices as $inv)
                                <tr>
                                    <td class="hb-mono" style="font-weight: 700;">{{ $inv->invoice_no }}</td>
                                    <td class="hb-mono">{{ $inv->fs_number ?? '—' }}</td>
                                    <td><span class="hb-pill hb-tone-slate">{{ strtoupper($inv->status) }}</span></td>
                                    <td class="hb-text-right hb-num">ETB {{ \App\Support\Rounding::formatMoney($inv->goods_incl_vat) }}</td>
                                    <td class="hb-text-right hb-num">ETB {{ \App\Support\Rounding::formatMoney($inv->deposit_total) }}</td>
                                    <td class="hb-text-right hb-num">ETB {{ \App\Support\Rounding::formatMoney($inv->empties_credit_total) }}</td>
                                    <td class="hb-text-right hb-num" style="font-weight: 700;">ETB {{ \App\Support\Rounding::formatMoney($inv->net_due) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="hb-empty">No recent depot invoices.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if (count($uncollected) > 0)
                    <div class="hb-subcard">
                        <div style="font-size: 0.8125rem; font-weight: 700; color: var(--hb-ink);">Paid-But-Uncollected Orders (Still Reserved)</div>
                        <ul style="margin: 0; padding-left: 18px; font-size: 0.8125rem; color: var(--hb-ink-secondary);">
                            @foreach ($uncollected as $order)
                                <li class="hb-num">
                                    <strong>{{ $order->order_no }}</strong>
                                    — Paid {{ $order->paid_at?->diffForHumans() ?? 'recently' }} (ETB {{ \App\Support\Rounding::formatMoney($order->goods_incl_vat) }})
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </details>
    </div>
</x-filament-panels::page>
