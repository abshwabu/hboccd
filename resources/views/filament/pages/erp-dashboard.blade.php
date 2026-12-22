<x-filament-panels::page>
    <style>
        .hb-dash {
            display: flex;
            flex-direction: column;
            gap: 1.75rem;
        }
        .hb-banner {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
            padding: 1.25rem 1.5rem;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .dark .hb-banner {
            background: #18181b;
            border-color: #27272a;
        }
        .hb-banner-title {
            font-size: 1.125rem;
            font-weight: 700;
            color: #111827;
            margin: 0;
        }
        .dark .hb-banner-title {
            color: #f4f4f5;
        }
        .hb-banner-sub {
            font-size: 0.875rem;
            color: #4b5563;
            margin: 0.25rem 0 0;
        }
        .dark .hb-banner-sub {
            color: #a1a1aa;
        }
        .hb-banner-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.35rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 600;
            background: #fef3c7;
            color: #92400e;
        }
        .dark .hb-banner-pill {
            background: rgba(245, 158, 11, 0.15);
            color: #fcd34d;
        }
        .hb-group-title {
            font-size: 0.8125rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #6b7280;
            margin: 0 0 0.75rem;
        }
        .dark .hb-group-title {
            color: #a1a1aa;
        }
        .hb-grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 1rem;
        }
        @media (min-width: 640px) {
            .hb-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (min-width: 1024px) {
            .hb-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }
        .hb-card {
            display: flex;
            flex-direction: column;
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 0.75rem;
            padding: 1.25rem;
            text-decoration: none;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
            transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
        }
        .dark .hb-card {
            background: #18181b;
            border-color: #27272a;
        }
        .hb-card:hover {
            border-color: #f59e0b;
            box-shadow: 0 6px 16px -4px rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
        }
        .dark .hb-card:hover {
            border-color: #fbbf24;
            box-shadow: 0 6px 16px -4px rgba(0, 0, 0, 0.45);
        }
        .hb-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }
        .hb-badge {
            display: inline-block;
            padding: 0.2rem 0.55rem;
            border-radius: 0.375rem;
            font-size: 0.7rem;
            font-weight: 700;
            background: #fef3c7;
            color: #b45309;
        }
        .dark .hb-badge {
            background: rgba(245, 158, 11, 0.18);
            color: #fcd34d;
        }
        .hb-open {
            font-size: 0.75rem;
            font-weight: 600;
            color: #9ca3af;
            transition: color 0.15s ease;
        }
        .hb-card:hover .hb-open {
            color: #d97706;
        }
        .dark .hb-card:hover .hb-open {
            color: #fbbf24;
        }
        .hb-card-title {
            font-size: 1rem;
            font-weight: 700;
            color: #111827;
            margin: 0.85rem 0 0;
        }
        .dark .hb-card-title {
            color: #f4f4f5;
        }
        .hb-card:hover .hb-card-title {
            color: #b45309;
        }
        .dark .hb-card:hover .hb-card-title {
            color: #fcd34d;
        }
        .hb-card-stat {
            font-size: 0.875rem;
            font-weight: 600;
            color: #374151;
            margin-top: 0.35rem;
        }
        .dark .hb-card-stat {
            color: #e4e4e7;
        }
        .hb-card-desc {
            font-size: 0.8125rem;
            line-height: 1.45;
            color: #6b7280;
            margin: 0.5rem 0 0;
        }
        .dark .hb-card-desc {
            color: #a1a1aa;
        }
    </style>

    @php
        $groupedCards = collect($cards)->groupBy('group');
    @endphp

    <div class="hb-dash">
        <div class="hb-banner">
            <div>
                <h2 class="hb-banner-title">Welcome — {{ $branchName }}</h2>
                <p class="hb-banner-sub">
                    Click any card below to jump straight to that task. You don’t need to search through the sidebar.
                </p>
            </div>
            <span class="hb-banner-pill">
                {{ count($cards) }} Quick Actions
            </span>
        </div>

        @foreach ($groupedCards as $groupName => $items)
            <section>
                <h3 class="hb-group-title">{{ $groupName }}</h3>
                <div class="hb-grid">
                    @foreach ($items as $card)
                        <a href="{{ $card['url'] }}" class="hb-card">
                            <div class="hb-card-top">
                                <span class="hb-badge">{{ $card['badge'] }}</span>
                                <span class="hb-open">Open &rarr;</span>
                            </div>
                            <h4 class="hb-card-title">{{ $card['title'] }}</h4>
                            <div class="hb-card-stat">{{ $card['stat'] }}</div>
                            <p class="hb-card-desc">{{ $card['desc'] }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
