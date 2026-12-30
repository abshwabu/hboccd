<x-filament-panels::page>
    @php($d = $this->productsData)

    <div class="hb-page">
        {{-- 3 Summary KPI Cards --}}
        <div class="hb-grid-3">
            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Total Available Cases</span>
                    <span class="hb-icon-box hb-tone-emerald">
                        <x-filament::icon icon="heroicon-o-cube" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">{{ \App\Support\Rounding::formatInt($d['total_cases']) }} cases</div>
                <div class="hb-kpi-sub">Across {{ \App\Support\Rounding::formatInt($d['in_stock_count']) }} in-stock product(s)</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">In-Stock Products</span>
                    <span class="hb-icon-box hb-tone-blue">
                        <x-filament::icon icon="heroicon-o-check-circle" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num">{{ \App\Support\Rounding::formatInt($d['in_stock_count']) }} / {{ \App\Support\Rounding::formatInt($d['total_products']) }}</div>
                <div class="hb-kpi-sub">Ready for POS &amp; Van Dispatch</div>
            </div>

            <div class="hb-kpi">
                <div class="hb-kpi-head">
                    <span class="hb-kpi-label">Out of Stock</span>
                    <span class="hb-icon-box {{ $d['out_of_stock_count'] > 0 ? 'hb-tone-crimson' : 'hb-tone-emerald' }}">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" />
                    </span>
                </div>
                <div class="hb-kpi-value hb-num" style="color: {{ $d['out_of_stock_count'] > 0 ? 'var(--hb-crimson-text)' : 'var(--hb-emerald-text)' }};">
                    {{ \App\Support\Rounding::formatInt($d['out_of_stock_count']) }}
                </div>
                <div class="hb-kpi-sub">Products with zero available stock</div>
            </div>
        </div>

        {{-- Search & Filter Toolbar --}}
        <div class="hb-toolbar">
            <div class="hb-toolbar-meta">
                <h2 class="hb-toolbar-title">Warehouse Products</h2>
                <p class="hb-toolbar-sub">View live branch stock and directly add (+) or deduct (-) cases with full audit ledger tracking</p>
            </div>
            <div class="hb-toolbar-controls">
                <input
                    type="text"
                    wire:model.live.debounce.250ms="search"
                    placeholder="Search product name, SKU, or brand..."
                    class="hb-input"
                    style="min-width: 240px;"
                />
                <div class="hb-segmented" role="group">
                    <button type="button" wire:click="$set('stockFilter', 'all')" class="hb-segmented-btn {{ $stockFilter === 'all' ? 'is-active' : '' }}">All</button>
                    <button type="button" wire:click="$set('stockFilter', 'in_stock')" class="hb-segmented-btn {{ $stockFilter === 'in_stock' ? 'is-active' : '' }}">In Stock</button>
                    <button type="button" wire:click="$set('stockFilter', 'out_of_stock')" class="hb-segmented-btn {{ $stockFilter === 'out_of_stock' ? 'is-active' : '' }}">Out of Stock</button>
                </div>
            </div>
        </div>

        {{-- Products & Quick Stock Actions Table --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Product Stock List</h3>
                    <p class="hb-panel-sub">Click "+ Add" to receive stock or "- Deduct" to issue/deduct stock via FEFO</p>
                </div>
                <span class="hb-pill hb-tone-slate hb-num">{{ count($d['rows']) }} product(s)</span>
            </div>

            <div class="hb-table-wrap">
                <table class="hb-table">
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Product</th>
                            <th>Pack Size</th>
                            <th class="hb-text-right">Available Cases</th>
                            <th class="hb-text-right">Available Units</th>
                            <th>Status</th>
                            <th class="hb-text-right">Stock Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['rows'] as $row)
                            <tr>
                                <td class="hb-mono" style="font-weight: 700;">{{ $row['code'] }}</td>
                                <td>
                                    <div style="font-weight: 600;">{{ $row['name'] }}</div>
                                    <div style="font-size: 0.75rem; color: var(--hb-ink-muted);">{{ $row['brand'] }}{{ $row['is_returnable'] ? ' · Returnable' : '' }}</div>
                                </td>
                                <td style="color: var(--hb-ink-secondary);">{{ $row['pack_size'] }} ({{ $row['units_per_case'] }}/cs)</td>
                                <td class="hb-text-right hb-num" style="font-weight: 700; color: {{ $row['available_cases'] > 0 ? 'var(--hb-emerald-text)' : 'var(--hb-crimson-text)' }};">
                                    {{ \App\Support\Rounding::formatInt($row['available_cases']) }}
                                </td>
                                <td class="hb-text-right hb-num" style="color: var(--hb-ink-secondary);">
                                    {{ \App\Support\Rounding::formatInt($row['available_units']) }}
                                </td>
                                <td>
                                    <span class="hb-pill {{ $row['available_cases'] > 0 ? 'hb-tone-emerald' : 'hb-tone-crimson' }}">
                                        {{ $row['available_cases'] > 0 ? 'In Stock' : 'Out of Stock' }}
                                    </span>
                                </td>
                                <td class="hb-text-right" style="white-space: nowrap;">
                                    <button
                                        type="button"
                                        wire:click="mountAction('addStock', { product_id: {{ $row['id'] }} })"
                                        class="hb-btn hb-btn-solid"
                                        style="padding: 5px 10px; font-size: 0.75rem;"
                                    >
                                        + Add
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="mountAction('deductStock', { product_id: {{ $row['id'] }} })"
                                        @disabled($row['available_cases'] <= 0)
                                        class="hb-btn hb-btn-outline"
                                        style="padding: 5px 10px; font-size: 0.75rem; {{ $row['available_cases'] <= 0 ? 'opacity: 0.45; cursor: not-allowed;' : '' }}"
                                    >
                                        - Deduct
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="hb-empty">No products match your search or filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
