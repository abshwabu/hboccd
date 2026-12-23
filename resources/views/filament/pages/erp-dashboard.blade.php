<x-filament-panels::page>
    @php
        $groupedCards = collect($cards)->groupBy('group');
        $groupNames = $groupedCards->keys()->values()->all();
    @endphp

    <div
        class="hb-page"
        x-data="{
            query: '',
            selectedGroup: 'all',
            activeWorkflow: '{{ $workflows[0]['id'] }}',
            matches(text, group) {
                if (this.selectedGroup !== 'all' && this.selectedGroup !== group) {
                    return false;
                }
                const q = this.query.trim().toLowerCase();
                if (!q) {
                    return true;
                }
                return text.toLowerCase().includes(q);
            },
            groupHasMatch(group, texts) {
                if (this.selectedGroup !== 'all' && this.selectedGroup !== group) {
                    return false;
                }
                const q = this.query.trim().toLowerCase();
                if (!q) {
                    return true;
                }
                return texts.some((t) => t.toLowerCase().includes(q));
            }
        }"
    >
        {{-- Enterprise Hero Header --}}
        <div class="hb-hero">
            <div class="hb-hero-main">
                <div class="hb-hero-eyebrow">
                    <span class="hb-live-dot" aria-hidden="true"></span>
                    <span>Official Coca-Cola Distributor · {{ $branchName }}</span>
                </div>
                <h2 class="hb-hero-title">Welcome to Haji Buno OCCD</h2>
                <p class="hb-hero-sub">
                    {{ $todayLabel }} — Pick a step-by-step daily guide below, search for any task in plain English, or click a module card to get started.
                </p>
            </div>

            <div class="hb-hero-actions">
                <a href="{{ url('/admin/cashier-pos') }}" class="hb-btn hb-btn-primary">
                    <x-filament::icon icon="heroicon-o-calculator" />
                    <span>Start a Sale (POS)</span>
                </a>
                <a href="{{ url('/admin/owner-dashboard') }}" class="hb-btn hb-btn-ghost">
                    <x-filament::icon icon="heroicon-o-presentation-chart-line" />
                    <span>Owner View</span>
                </a>
                <a href="{{ url('/admin/hr-dashboard') }}" class="hb-btn hb-btn-ghost">
                    <x-filament::icon icon="heroicon-o-users" />
                    <span>HR</span>
                </a>
                <a href="{{ url('/admin/fleet-cost-dashboard') }}" class="hb-btn hb-btn-ghost">
                    <x-filament::icon icon="heroicon-o-truck" />
                    <span>Fleet Costs</span>
                </a>
            </div>
        </div>

        {{-- Context & Attention Notice for Non-Technical Staff --}}
        @if ($isConsolidated || $pendingApprovals > 0)
            <div class="hb-guide-banner {{ $pendingApprovals > 0 ? 'is-amber' : '' }}">
                <div class="hb-guide-banner-left">
                    <x-filament::icon :icon="$pendingApprovals > 0 ? 'heroicon-o-bell-alert' : 'heroicon-o-information-circle'" />
                    <div>
                        @if ($isConsolidated)
                            <p class="hb-guide-title">You are viewing All Branches together (Read-Only mode)</p>
                            <p class="hb-guide-text">
                                Great for reviewing totals across the company. To create a sale, receive stock, or record expenses, switch to a specific branch using the dropdown in the top-right corner.
                            </p>
                        @endif
                        @if ($pendingApprovals > 0)
                            <p class="hb-guide-title" @if($isConsolidated) style="margin-top: 8px;" @endif>
                                {{ number_format($pendingApprovals) }} {{ $pendingApprovals === 1 ? 'item is' : 'items are' }} waiting for manager approval
                            </p>
                            <p class="hb-guide-text">
                                Pending approvals can hold up credit sales, stock adjustments, or discounts. Review them from the Owner Dashboard.
                            </p>
                        @endif
                    </div>
                </div>
                @if ($pendingApprovals > 0)
                    <a href="{{ url('/admin/owner-dashboard') }}" class="hb-pill hb-tone-amber" style="text-decoration: none; padding: 7px 12px;">
                        Review Pending Items &rarr;
                    </a>
                @endif
            </div>
        @endif

        {{-- Live Operational KPI Strip --}}
        <div class="hb-grid-4">
            @foreach ($kpis as $kpi)
                <div class="hb-kpi">
                    <div class="hb-kpi-head">
                        <span class="hb-kpi-label">{{ $kpi['label'] }}</span>
                        <span class="hb-icon-box hb-tone-{{ $kpi['tone'] }}">
                            <x-filament::icon :icon="$kpi['icon']" />
                        </span>
                    </div>
                    <div class="hb-kpi-value hb-num">
                        {{ $kpi['value'] }}
                        @if (! empty($kpi['unit']))
                            <span style="font-size: 0.75rem; font-weight: 500; color: var(--hb-ink-muted);">{{ $kpi['unit'] }}</span>
                        @endif
                    </div>
                    <div class="hb-kpi-foot">
                        <span>{{ $kpi['meta_label'] }}</span>
                        <strong class="hb-num">{{ $kpi['meta_value'] }}</strong>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Step-by-Step Daily Workflow Guides --}}
        <div class="hb-panel">
            <div class="hb-panel-header">
                <div>
                    <h3 class="hb-panel-title">Not sure where to start? Follow a Step-by-Step Daily Guide</h3>
                    <p class="hb-panel-sub">Choose what you are doing right now — click any step to jump straight to the right screen in order.</p>
                </div>
                <span class="hb-pill hb-tone-crimson">Guided Playbooks</span>
            </div>

            <div class="hb-workflow-tabs" role="tablist" aria-label="Daily workflows">
                @foreach ($workflows as $wf)
                    <button
                        type="button"
                        role="tab"
                        @click="activeWorkflow = '{{ $wf['id'] }}'"
                        :class="{ 'is-active': activeWorkflow === '{{ $wf['id'] }}' }"
                        class="hb-workflow-tab"
                    >
                        <x-filament::icon :icon="$wf['icon']" />
                        <span>{{ $wf['label'] }}</span>
                    </button>
                @endforeach
            </div>

            <div class="hb-panel-body">
                @foreach ($workflows as $wf)
                    <div x-show="activeWorkflow === '{{ $wf['id'] }}'" x-cloak>
                        <p style="margin: 0 0 14px; font-size: 0.8125rem; color: var(--hb-ink-secondary);">
                            {{ $wf['summary'] }}
                        </p>
                        <div class="hb-steps-grid">
                            @foreach ($wf['steps'] as $index => $step)
                                <a href="{{ $step['url'] }}" class="hb-step-card">
                                    <div class="hb-step-head">
                                        <span class="hb-step-num">{{ $index + 1 }}</span>
                                        <span style="font-size: 0.7rem; font-weight: 600; color: var(--hb-ink-muted);">
                                            Step {{ $index + 1 }} of {{ count($wf['steps']) }}
                                        </span>
                                    </div>
                                    <h4 class="hb-step-title">{{ $step['title'] }}</h4>
                                    <p class="hb-step-desc">{{ $step['desc'] }}</p>
                                    <span class="hb-step-cta">{{ $step['cta'] }} &rarr;</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Instant Plain-English Task Finder --}}
        <div class="hb-search-bar">
            <div class="hb-search-input-wrap">
                <span class="hb-search-icon" aria-hidden="true">
                    <x-filament::icon icon="heroicon-o-magnifying-glass" />
                </span>
                <input
                    type="text"
                    x-model="query"
                    placeholder="What do you want to do? Try: sell, bank deposit, van, stock, expense, customer..."
                    class="hb-search-input"
                    aria-label="Find a task or screen"
                />
                <button
                    type="button"
                    x-show="query.length > 0"
                    x-cloak
                    @click="query = ''"
                    class="hb-search-clear"
                >
                    Clear
                </button>
            </div>

            <div class="hb-chip-row" role="group" aria-label="Filter by department">
                <button
                    type="button"
                    @click="selectedGroup = 'all'"
                    :class="{ 'is-active': selectedGroup === 'all' }"
                    class="hb-chip"
                >
                    All ({{ count($cards) }})
                </button>
                @foreach ($groupNames as $gName)
                    <button
                        type="button"
                        @click="selectedGroup = @js($gName)"
                        :class="{ 'is-active': selectedGroup === @js($gName) }"
                        class="hb-chip"
                    >
                        {{ $gName }}
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Categorized Enterprise Workspaces --}}
        @foreach ($groupedCards as $groupName => $items)
            @php
                $groupSearchBlob = $items->map(static fn (array $c): string => implode(' ', [
                    $c['title'],
                    $c['desc'],
                    $c['when'] ?? '',
                    $c['keywords'] ?? '',
                    $c['badge'],
                ]))->values()->all();
            @endphp
            <section x-show="groupHasMatch(@js($groupName), @js($groupSearchBlob))">
                <div class="hb-section-head">
                    <h3 class="hb-section-title">
                        <span class="hb-section-dot" aria-hidden="true"></span>
                        <span>{{ $groupName }}</span>
                    </h3>
                    <span class="hb-pill hb-tone-slate">{{ $items->count() }} modules</span>
                </div>

                <div class="hb-grid-3">
                    @foreach ($items as $card)
                        @php
                            $cardSearchText = implode(' ', [
                                $card['title'],
                                $card['desc'],
                                $card['when'] ?? '',
                                $card['keywords'] ?? '',
                                $card['badge'],
                            ]);
                        @endphp
                        <a
                            href="{{ $card['url'] }}"
                            class="hb-action-card"
                            x-show="matches(@js($cardSearchText), @js($groupName))"
                        >
                            <div class="hb-action-top">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span class="hb-icon-box hb-tone-{{ $card['tone'] ?? 'crimson' }}">
                                        <x-filament::icon :icon="$card['icon'] ?? 'heroicon-o-squares-2x2'" />
                                    </span>
                                    <span class="hb-pill hb-tone-{{ $card['tone'] ?? 'crimson' }}">
                                        {{ $card['badge'] }}
                                    </span>
                                </div>
                                <span class="hb-action-arrow">
                                    <span>Open</span>
                                    <span aria-hidden="true">&rarr;</span>
                                </span>
                            </div>

                            <div>
                                <h4 class="hb-action-title">{{ $card['title'] }}</h4>
                                <div class="hb-action-stat hb-num" style="margin-top: 4px;">{{ $card['stat'] }}</div>
                            </div>

                            <p class="hb-action-desc">{{ $card['desc'] }}</p>

                            @if (! empty($card['when']))
                                <div class="hb-card-when">
                                    <strong>When to use:</strong> {{ $card['when'] }}
                                </div>
                            @endif
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach

        {{-- Collapsible Quick Glossary & Tips for New Staff --}}
        <details class="hb-details">
            <summary>
                <span style="display: inline-flex; align-items: center; gap: 10px;">
                    <span class="hb-icon-box hb-tone-blue" style="width: 30px; height: 30px; border-radius: 8px;">
                        <x-filament::icon icon="heroicon-o-question-mark-circle" />
                    </span>
                    <span>Quick Glossary &amp; Tips for New Staff (FEFO, GRN, Empties, FS #, Van Settlement)</span>
                </span>
                <span class="hb-pill hb-tone-slate">Click to expand</span>
            </summary>
            <div class="hb-details-body">
                <div class="hb-glossary-grid">
                    @foreach ($glossary as $item)
                        <div class="hb-glossary-item">
                            <p class="hb-glossary-term">{{ $item['term'] }}</p>
                            <p class="hb-glossary-def">{{ $item['def'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </details>
    </div>
</x-filament-panels::page>
