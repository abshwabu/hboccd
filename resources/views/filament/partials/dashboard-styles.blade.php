<style>
    /* =========================================================================
       Haji Buno OCCD ERP — Enterprise Dashboard Design System
       Low-saturation crimson & slate palette, halation-free light & dark modes,
       4px spacing scale, concentric border radii, tabular numerals.
       ========================================================================= */

    :root {
        --hb-crimson: #b91c1c;
        --hb-crimson-deep: #8f1219;
        --hb-crimson-soft: #fef2f2;
        --hb-crimson-border: #fecaca;
        --hb-crimson-text: #991b1b;

        --hb-surface: #fcfdfe;
        --hb-surface-subtle: #f4f6f9;
        --hb-surface-hover: #f8fafc;
        --hb-border: #e2e8f0;
        --hb-border-strong: #cbd5e1;

        --hb-ink: #0f172a;
        --hb-ink-secondary: #475569;
        --hb-ink-muted: #64748b;

        --hb-emerald-bg: #ecfdf5;
        --hb-emerald-text: #047857;
        --hb-emerald-border: #a7f3d0;

        --hb-amber-bg: #fffbeb;
        --hb-amber-text: #b45309;
        --hb-amber-border: #fde68a;

        --hb-blue-bg: #eff6ff;
        --hb-blue-text: #1d4ed8;
        --hb-blue-border: #bfdbfe;

        --hb-slate-bg: #f1f5f9;
        --hb-slate-text: #334155;
        --hb-slate-border: #cbd5e1;

        --hb-ease: cubic-bezier(0.4, 0, 0.2, 1);
        --hb-shadow-sm: 0 1px 2px rgba(15, 23, 42, 0.04), 0 1px 3px rgba(15, 23, 42, 0.03);
        --hb-shadow-md: 0 8px 24px -6px rgba(15, 23, 42, 0.08), 0 2px 6px -2px rgba(15, 23, 42, 0.04);
    }

    .dark {
        --hb-crimson: #e0646c;
        --hb-crimson-deep: #b91c1c;
        --hb-crimson-soft: rgba(224, 100, 108, 0.14);
        --hb-crimson-border: rgba(224, 100, 108, 0.28);
        --hb-crimson-text: #fca5a5;

        --hb-surface: #141922;
        --hb-surface-subtle: #1b222e;
        --hb-surface-hover: #202837;
        --hb-border: rgba(255, 255, 255, 0.08);
        --hb-border-strong: rgba(255, 255, 255, 0.15);

        --hb-ink: #f1f5f9;
        --hb-ink-secondary: #cbd5e1;
        --hb-ink-muted: #94a3b8;

        --hb-emerald-bg: rgba(16, 185, 129, 0.14);
        --hb-emerald-text: #6ee7b7;
        --hb-emerald-border: rgba(16, 185, 129, 0.28);

        --hb-amber-bg: rgba(245, 158, 11, 0.14);
        --hb-amber-text: #fcd34d;
        --hb-amber-border: rgba(245, 158, 11, 0.28);

        --hb-blue-bg: rgba(59, 130, 246, 0.14);
        --hb-blue-text: #93c5fd;
        --hb-blue-border: rgba(59, 130, 246, 0.28);

        --hb-slate-bg: rgba(148, 163, 184, 0.14);
        --hb-slate-text: #cbd5e1;
        --hb-slate-border: rgba(148, 163, 184, 0.24);

        --hb-shadow-sm: none;
        --hb-shadow-md: none;
    }

    /* Brand lockup in sidebar / topbar */
    .hb-brand {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        line-height: 1.15;
    }
    .hb-brand-mark {
        width: 32px;
        height: 32px;
        flex-shrink: 0;
        display: inline-flex;
        border-radius: 9px;
        overflow: hidden;
    }
    .hb-brand-mark svg {
        width: 100%;
        height: 100%;
        display: block;
    }
    .hb-brand-text {
        display: flex;
        flex-direction: column;
        gap: 1px;
    }
    .hb-brand-name {
        font-size: 0.9375rem;
        font-weight: 700;
        letter-spacing: -0.015em;
        color: var(--hb-ink);
    }
    .hb-brand-sub {
        font-size: 0.6875rem;
        font-weight: 500;
        letter-spacing: 0.01em;
        color: var(--hb-ink-muted);
    }

    /* Core dashboard wrapper & utilities */
    .hb-page {
        display: flex;
        flex-direction: column;
        gap: 24px;
    }
    .hb-num {
        font-variant-numeric: tabular-nums;
    }
    .hb-mono {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-variant-numeric: tabular-nums;
    }

    /* Enterprise Hero Header */
    .hb-hero {
        position: relative;
        overflow: hidden;
        border-radius: 16px;
        padding: 24px 28px;
        background: linear-gradient(135deg, #1b1114 0%, #2a1317 48%, #5e151d 100%);
        border: 1px solid rgba(255, 255, 255, 0.08);
        color: #f8fafc;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        box-shadow: 0 12px 32px -12px rgba(94, 21, 29, 0.45);
    }
    .dark .hb-hero {
        background: linear-gradient(135deg, #151821 0%, #241419 52%, #47141b 100%);
        border-color: rgba(255, 255, 255, 0.1);
        box-shadow: none;
    }
    .hb-hero::before {
        content: "";
        position: absolute;
        top: -80px;
        right: -60px;
        width: 280px;
        height: 280px;
        border-radius: 9999px;
        background: radial-gradient(circle, rgba(220, 38, 38, 0.28) 0%, rgba(220, 38, 38, 0) 70%);
        pointer-events: none;
    }
    .hb-hero::after {
        content: "";
        position: absolute;
        bottom: -90px;
        left: 30%;
        width: 240px;
        height: 240px;
        border-radius: 9999px;
        background: radial-gradient(circle, rgba(255, 255, 255, 0.06) 0%, rgba(255, 255, 255, 0) 70%);
        pointer-events: none;
    }
    .hb-hero-main {
        position: relative;
        z-index: 1;
        display: flex;
        flex-direction: column;
        gap: 8px;
        max-width: 640px;
    }
    .hb-hero-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 0.75rem;
        font-weight: 600;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: #fecaca;
    }
    .hb-live-dot {
        width: 8px;
        height: 8px;
        border-radius: 9999px;
        background: #34d399;
        box-shadow: 0 0 0 3px rgba(52, 211, 153, 0.25);
        flex-shrink: 0;
    }
    .hb-hero-title {
        margin: 0;
        font-size: 1.5rem;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: #f8fafc;
        line-height: 1.25;
    }
    .hb-hero-sub {
        margin: 0;
        font-size: 0.875rem;
        color: rgba(241, 245, 249, 0.78);
        line-height: 1.5;
    }
    .hb-hero-actions {
        position: relative;
        z-index: 1;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }
    .hb-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 9px 16px;
        border-radius: 10px;
        font-size: 0.8125rem;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        border: 1px solid transparent;
        transition: background-color 0.2s var(--hb-ease), border-color 0.2s var(--hb-ease), transform 0.15s var(--hb-ease);
    }
    .hb-btn:active {
        transform: scale(0.98);
    }
    .hb-btn svg {
        width: 16px;
        height: 16px;
        flex-shrink: 0;
    }
    .hb-btn-primary {
        background: #ffffff;
        color: #991b1b;
    }
    .hb-btn-primary:hover {
        background: #fef2f2;
    }
    .hb-btn-ghost {
        background: rgba(255, 255, 255, 0.1);
        color: #f8fafc;
        border-color: rgba(255, 255, 255, 0.18);
    }
    .hb-btn-ghost:hover {
        background: rgba(255, 255, 255, 0.16);
        border-color: rgba(255, 255, 255, 0.28);
    }
    .hb-btn-solid {
        background: var(--hb-crimson);
        color: #ffffff;
        border-color: var(--hb-crimson);
    }
    .hb-btn-solid:hover {
        background: var(--hb-crimson-deep);
        border-color: var(--hb-crimson-deep);
    }
    .hb-btn-outline {
        background: var(--hb-surface-subtle);
        color: var(--hb-ink);
        border-color: var(--hb-border-strong);
    }
    .hb-btn-outline:hover {
        background: var(--hb-surface-hover);
        border-color: var(--hb-crimson);
    }

    /* Filter Toolbar (Owner & Fleet Dashboards) */
    .hb-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        padding: 16px 20px;
        border-radius: 14px;
        background: var(--hb-surface);
        border: 1px solid var(--hb-border);
        box-shadow: var(--hb-shadow-sm);
    }
    .hb-toolbar-meta {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }
    .hb-toolbar-title {
        font-size: 0.9375rem;
        font-weight: 700;
        color: var(--hb-ink);
        margin: 0;
    }
    .hb-toolbar-sub {
        font-size: 0.8125rem;
        color: var(--hb-ink-muted);
        margin: 0;
    }
    .hb-toolbar-controls {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 12px;
    }
    .hb-field {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }
    .hb-field label {
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--hb-ink-muted);
        white-space: nowrap;
    }
    .hb-input {
        height: 36px;
        padding: 0 12px;
        border-radius: 8px;
        border: 1px solid var(--hb-border-strong);
        background-color: var(--hb-surface-subtle);
        color: var(--hb-ink);
        font-size: 0.8125rem;
        font-weight: 500;
        transition: border-color 0.2s var(--hb-ease), background-color 0.2s var(--hb-ease);
    }
    select.hb-input {
        padding-right: 2.25rem;
        background-repeat: no-repeat !important;
        background-position: right 0.6rem center !important;
        background-size: 1.15em 1.15em !important;
    }
    .hb-input:focus {
        outline: none;
        border-color: var(--hb-crimson);
        background-color: var(--hb-surface);
    }
    .hb-segmented {
        display: inline-flex;
        padding: 3px;
        border-radius: 10px;
        background: var(--hb-surface-subtle);
        border: 1px solid var(--hb-border);
        gap: 2px;
    }
    .hb-segmented-btn {
        padding: 6px 12px;
        border-radius: 7px;
        font-size: 0.75rem;
        font-weight: 600;
        border: none;
        background: transparent;
        color: var(--hb-ink-muted);
        cursor: pointer;
        transition: background-color 0.2s var(--hb-ease), color 0.2s var(--hb-ease);
    }
    .hb-segmented-btn.is-active {
        background: var(--hb-surface);
        color: var(--hb-ink);
        box-shadow: var(--hb-shadow-sm);
    }
    .dark .hb-segmented-btn.is-active {
        background: #273244;
        color: #f8fafc;
    }

    /* Responsive Grids */
    .hb-grid-2 {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 16px;
    }
    .hb-grid-3 {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 16px;
    }
    .hb-grid-4 {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 16px;
    }
    .hb-grid-5 {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 12px;
    }
    @media (min-width: 640px) {
        .hb-grid-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .hb-grid-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .hb-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .hb-grid-5 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .hb-grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .hb-grid-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .hb-grid-5 { grid-template-columns: repeat(5, minmax(0, 1fr)); }
    }

    /* KPI Stat Tiles */
    .hb-kpi {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 12px;
        padding: 18px 20px;
        border-radius: 16px;
        background: var(--hb-surface);
        border: 1px solid var(--hb-border);
        box-shadow: var(--hb-shadow-sm);
        transition: border-color 0.2s var(--hb-ease), transform 0.2s var(--hb-ease);
    }
    .hb-kpi-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .hb-kpi-label {
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--hb-ink-muted);
    }
    .hb-icon-box {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        border: 1px solid transparent;
    }
    .hb-icon-box svg {
        width: 18px;
        height: 18px;
    }
    .hb-tone-crimson {
        background: var(--hb-crimson-soft);
        color: var(--hb-crimson-text);
        border-color: var(--hb-crimson-border);
    }
    .hb-tone-emerald {
        background: var(--hb-emerald-bg);
        color: var(--hb-emerald-text);
        border-color: var(--hb-emerald-border);
    }
    .hb-tone-amber {
        background: var(--hb-amber-bg);
        color: var(--hb-amber-text);
        border-color: var(--hb-amber-border);
    }
    .hb-tone-blue {
        background: var(--hb-blue-bg);
        color: var(--hb-blue-text);
        border-color: var(--hb-blue-border);
    }
    .hb-tone-slate {
        background: var(--hb-slate-bg);
        color: var(--hb-slate-text);
        border-color: var(--hb-slate-border);
    }
    .hb-kpi-value {
        font-size: 1.5rem;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: var(--hb-ink);
        line-height: 1.2;
    }
    .hb-kpi-foot {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding-top: 10px;
        border-top: 1px solid var(--hb-border);
        font-size: 0.75rem;
        color: var(--hb-ink-muted);
    }
    .hb-kpi-foot strong {
        color: var(--hb-ink-secondary);
        font-weight: 600;
    }

    /* Section Headers & Panels */
    .hb-section-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 12px;
    }
    .hb-section-title {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 0.8125rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--hb-ink-muted);
        margin: 0;
    }
    .hb-section-dot {
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        background: var(--hb-crimson);
    }
    .hb-panel {
        border-radius: 16px;
        background: var(--hb-surface);
        border: 1px solid var(--hb-border);
        box-shadow: var(--hb-shadow-sm);
        overflow: hidden;
    }
    .hb-panel-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 16px 20px;
        border-bottom: 1px solid var(--hb-border);
    }
    .hb-panel-title {
        font-size: 0.9375rem;
        font-weight: 700;
        color: var(--hb-ink);
        margin: 0;
    }
    .hb-panel-sub {
        font-size: 0.75rem;
        color: var(--hb-ink-muted);
        margin: 2px 0 0;
    }
    .hb-panel-body {
        padding: 20px;
    }

    /* Interactive Action Cards (ERP Dashboard) */
    .hb-action-card {
        position: relative;
        display: flex;
        flex-direction: column;
        gap: 12px;
        padding: 18px 20px;
        border-radius: 16px;
        background: var(--hb-surface);
        border: 1px solid var(--hb-border);
        text-decoration: none;
        box-shadow: var(--hb-shadow-sm);
        transition: border-color 0.2s var(--hb-ease), box-shadow 0.2s var(--hb-ease), transform 0.2s var(--hb-ease), background-color 0.2s var(--hb-ease);
    }
    .hb-action-card:hover {
        border-color: var(--hb-crimson);
        box-shadow: var(--hb-shadow-md);
        transform: translateY(-2px);
    }
    .dark .hb-action-card:hover {
        background: var(--hb-surface-hover);
        box-shadow: none;
    }
    .hb-action-card:active {
        transform: translateY(0) scale(0.99);
    }
    .hb-action-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .hb-action-arrow {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--hb-ink-muted);
        transition: color 0.2s var(--hb-ease), transform 0.2s var(--hb-ease);
    }
    .hb-action-card:hover .hb-action-arrow {
        color: var(--hb-crimson);
        transform: translateX(3px);
    }
    .hb-action-title {
        margin: 0;
        font-size: 0.9375rem;
        font-weight: 700;
        color: var(--hb-ink);
        transition: color 0.2s var(--hb-ease);
    }
    .hb-action-card:hover .hb-action-title {
        color: var(--hb-crimson-text);
    }
    .hb-action-stat {
        font-size: 0.8125rem;
        font-weight: 600;
        color: var(--hb-ink-secondary);
    }
    .hb-action-desc {
        margin: 0;
        font-size: 0.8125rem;
        line-height: 1.5;
        color: var(--hb-ink-muted);
    }

    /* Pills & Badges */
    .hb-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 3px 9px;
        border-radius: 9999px;
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: 0.02em;
        border: 1px solid transparent;
        white-space: nowrap;
    }
    .hb-pill-dot {
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        background: currentColor;
    }

    /* Progress Bars */
    .hb-progress-track {
        width: 100%;
        height: 6px;
        border-radius: 9999px;
        background: var(--hb-surface-subtle);
        overflow: hidden;
    }
    .hb-progress-fill {
        height: 100%;
        border-radius: 9999px;
        transition: width 0.35s var(--hb-ease);
    }
    .hb-fill-crimson { background: var(--hb-crimson); }
    .hb-fill-emerald { background: #10b981; }
    .hb-fill-amber { background: #f59e0b; }
    .hb-fill-blue { background: #3b82f6; }

    /* Modern Data Tables */
    .hb-table-wrap {
        width: 100%;
        overflow-x: auto;
    }
    .hb-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
        font-size: 0.8125rem;
    }
    .hb-table th {
        padding: 11px 16px;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--hb-ink-muted);
        background: var(--hb-surface-subtle);
        border-bottom: 1px solid var(--hb-border);
        white-space: nowrap;
    }
    .hb-table td {
        padding: 12px 16px;
        color: var(--hb-ink);
        border-bottom: 1px solid var(--hb-border);
        vertical-align: middle;
    }
    .hb-table tbody tr:last-child td {
        border-bottom: none;
    }
    .hb-table tbody tr {
        transition: background-color 0.15s var(--hb-ease);
    }
    .hb-table tbody tr:hover {
        background: var(--hb-surface-hover);
    }
    .hb-text-right {
        text-align: right;
    }

    /* Sub-cards inside panels */
    .hb-subcard {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 16px;
        border-radius: 12px;
        background: var(--hb-surface-subtle);
        border: 1px solid var(--hb-border);
    }

    /* Empty states */
    .hb-empty {
        padding: 32px 16px;
        text-align: center;
        color: var(--hb-ink-muted);
        font-size: 0.8125rem;
    }

    /* Non-Technical Guidance: Search Bar, Workflow Stepper, Callouts & Help Drawers */
    .hb-search-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 12px;
        padding: 14px 18px;
        border-radius: 14px;
        background: var(--hb-surface);
        border: 1px solid var(--hb-border);
        box-shadow: var(--hb-shadow-sm);
    }
    .hb-search-input-wrap {
        position: relative;
        flex: 1 1 260px;
        display: flex;
        align-items: center;
    }
    .hb-search-icon {
        position: absolute;
        left: 12px;
        width: 18px;
        height: 18px;
        color: var(--hb-ink-muted);
        pointer-events: none;
    }
    .hb-search-input {
        width: 100%;
        height: 40px;
        padding: 0 36px 0 38px;
        border-radius: 10px;
        border: 1px solid var(--hb-border-strong);
        background: var(--hb-surface-subtle);
        color: var(--hb-ink);
        font-size: 0.875rem;
        transition: border-color 0.2s var(--hb-ease), background-color 0.2s var(--hb-ease);
    }
    .hb-search-input:focus {
        outline: none;
        border-color: var(--hb-crimson);
        background: var(--hb-surface);
    }
    .hb-search-clear {
        position: absolute;
        right: 10px;
        border: none;
        background: transparent;
        color: var(--hb-ink-muted);
        cursor: pointer;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 4px 6px;
        border-radius: 6px;
    }
    .hb-search-clear:hover {
        color: var(--hb-ink);
        background: var(--hb-border);
    }
    .hb-chip-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
    }
    .hb-chip {
        padding: 6px 12px;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
        border: 1px solid var(--hb-border);
        background: var(--hb-surface-subtle);
        color: var(--hb-ink-secondary);
        cursor: pointer;
        transition: all 0.15s var(--hb-ease);
    }
    .hb-chip:hover {
        border-color: var(--hb-crimson);
        color: var(--hb-crimson-text);
    }
    .hb-chip.is-active {
        background: var(--hb-crimson);
        border-color: var(--hb-crimson);
        color: #ffffff;
    }
    .dark .hb-chip.is-active {
        background: #b91c1c;
        border-color: #b91c1c;
        color: #ffffff;
    }

    /* Guided Step-by-Step Workflow Tabs */
    .hb-workflow-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        padding: 14px 20px;
        background: var(--hb-surface-subtle);
        border-bottom: 1px solid var(--hb-border);
    }
    .hb-workflow-tab {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 8px 14px;
        border-radius: 10px;
        font-size: 0.8125rem;
        font-weight: 600;
        border: 1px solid var(--hb-border);
        background: var(--hb-surface);
        color: var(--hb-ink-secondary);
        cursor: pointer;
        transition: all 0.2s var(--hb-ease);
    }
    .hb-workflow-tab svg {
        width: 16px;
        height: 16px;
        flex-shrink: 0;
    }
    .hb-workflow-tab:hover {
        border-color: var(--hb-crimson);
        color: var(--hb-ink);
    }
    .hb-workflow-tab.is-active {
        background: var(--hb-crimson-soft);
        border-color: var(--hb-crimson);
        color: var(--hb-crimson-text);
    }
    .hb-steps-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 12px;
    }
    @media (min-width: 640px) {
        .hb-steps-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .hb-steps-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }
    .hb-step-card {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 16px;
        border-radius: 12px;
        background: var(--hb-surface-subtle);
        border: 1px solid var(--hb-border);
        text-decoration: none;
        transition: border-color 0.2s var(--hb-ease), transform 0.2s var(--hb-ease), background-color 0.2s var(--hb-ease);
    }
    .hb-step-card:hover {
        border-color: var(--hb-crimson);
        background: var(--hb-surface);
        transform: translateY(-2px);
    }
    .hb-step-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }
    .hb-step-num {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 24px;
        height: 24px;
        border-radius: 9999px;
        background: var(--hb-crimson);
        color: #ffffff;
        font-size: 0.75rem;
        font-weight: 700;
        flex-shrink: 0;
    }
    .dark .hb-step-num {
        background: #b91c1c;
    }
    .hb-step-title {
        margin: 0;
        font-size: 0.875rem;
        font-weight: 700;
        color: var(--hb-ink);
    }
    .hb-step-desc {
        margin: 0;
        font-size: 0.78125rem;
        line-height: 1.45;
        color: var(--hb-ink-muted);
    }
    .hb-step-cta {
        margin-top: auto;
        padding-top: 6px;
        font-size: 0.75rem;
        font-weight: 600;
        color: var(--hb-crimson-text);
    }

    /* Friendly Guidance / Notice Callout */
    .hb-guide-banner {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 18px;
        border-radius: 14px;
        background: var(--hb-blue-bg);
        border: 1px solid var(--hb-blue-border);
        color: var(--hb-ink);
        font-size: 0.8125rem;
        line-height: 1.5;
    }
    .hb-guide-banner.is-amber {
        background: var(--hb-amber-bg);
        border-color: var(--hb-amber-border);
    }
    .hb-guide-banner-left {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        flex: 1 1 300px;
    }
    .hb-guide-banner-left svg {
        width: 20px;
        height: 20px;
        flex-shrink: 0;
        margin-top: 2px;
    }
    .hb-guide-title {
        font-weight: 700;
        color: var(--hb-ink);
        margin: 0 0 2px;
    }
    .hb-guide-text {
        margin: 0;
        color: var(--hb-ink-secondary);
    }

    /* Collapsible Plain-English Help / Glossary */
    .hb-details {
        border-radius: 14px;
        background: var(--hb-surface);
        border: 1px solid var(--hb-border);
        overflow: hidden;
    }
    .hb-details summary {
        list-style: none;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 18px;
        cursor: pointer;
        font-size: 0.875rem;
        font-weight: 700;
        color: var(--hb-ink);
        user-select: none;
    }
    .hb-details summary::-webkit-details-marker {
        display: none;
    }
    .hb-details summary:hover {
        background: var(--hb-surface-hover);
    }
    .hb-details-body {
        padding: 0 18px 18px;
        border-top: 1px solid var(--hb-border);
    }
    .hb-glossary-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 12px;
        padding-top: 14px;
    }
    @media (min-width: 640px) {
        .hb-glossary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1024px) {
        .hb-glossary-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    .hb-glossary-item {
        padding: 12px 14px;
        border-radius: 10px;
        background: var(--hb-surface-subtle);
        border: 1px solid var(--hb-border);
    }
    .hb-glossary-term {
        font-size: 0.8125rem;
        font-weight: 700;
        color: var(--hb-ink);
        margin: 0 0 4px;
    }
    .hb-glossary-def {
        font-size: 0.78125rem;
        line-height: 1.45;
        color: var(--hb-ink-muted);
        margin: 0;
    }
    .hb-card-when {
        font-size: 0.75rem;
        color: var(--hb-ink-muted);
        padding-top: 8px;
        border-top: 1px dashed var(--hb-border);
        margin-top: auto;
    }
    .hb-card-when strong {
        color: var(--hb-ink-secondary);
        font-weight: 600;
    }

    /* Cashier POS 3-Step Flow Styles */
    .hb-pos-stepper {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
    }
    .hb-pos-step {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 16px;
        border-radius: 14px;
        background: var(--hb-surface);
        border: 1px solid var(--hb-border);
        cursor: pointer;
        text-align: left;
        transition: all 0.2s var(--hb-ease);
    }
    .hb-pos-step:disabled {
        opacity: 0.55;
        cursor: not-allowed;
    }
    .hb-pos-step.is-active {
        border-color: var(--hb-crimson);
        background: var(--hb-crimson-soft);
    }
    .hb-pos-step.is-done {
        border-color: var(--hb-emerald-border);
    }
    .hb-pos-step-badge {
        width: 28px;
        height: 28px;
        border-radius: 9999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        font-weight: 700;
        flex-shrink: 0;
        background: var(--hb-surface-subtle);
        color: var(--hb-ink-muted);
        border: 1px solid var(--hb-border);
    }
    .hb-pos-step.is-active .hb-pos-step-badge {
        background: var(--hb-crimson);
        color: #ffffff;
        border-color: var(--hb-crimson);
    }
    .hb-pos-step.is-done .hb-pos-step-badge {
        background: #10b981;
        color: #ffffff;
        border-color: #10b981;
    }
    .hb-pos-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 20px;
        align-items: start;
    }
    @media (min-width: 1024px) {
        .hb-pos-layout {
            grid-template-columns: minmax(0, 1.85fr) minmax(300px, 1fr);
        }
    }
    .hb-pos-products-grid {
        display: grid;
        grid-template-columns: repeat(1, minmax(0, 1fr));
        gap: 12px;
    }
    @media (min-width: 640px) {
        .hb-pos-products-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    .hb-pos-product {
        display: flex;
        flex-direction: column;
        gap: 10px;
        padding: 14px 16px;
        border-radius: 14px;
        background: var(--hb-surface);
        border: 1px solid var(--hb-border);
        transition: border-color 0.2s var(--hb-ease), transform 0.15s var(--hb-ease);
    }
    .hb-pos-product.is-selected {
        border-color: var(--hb-crimson);
        background: var(--hb-crimson-soft);
    }
    .hb-pos-qty-bar {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .hb-pos-qty-btn {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        border: 1px solid var(--hb-border-strong);
        background: var(--hb-surface);
        color: var(--hb-ink);
        font-weight: 700;
        font-size: 0.9rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: background-color 0.15s var(--hb-ease), border-color 0.15s var(--hb-ease);
    }
    .hb-pos-qty-btn:hover {
        border-color: var(--hb-crimson);
        color: var(--hb-crimson-text);
    }
    .hb-pos-qty-input {
        width: 54px;
        height: 30px;
        text-align: center;
        border-radius: 8px;
        border: 1px solid var(--hb-border-strong);
        background: var(--hb-surface);
        color: var(--hb-ink);
        font-size: 0.8125rem;
        font-weight: 700;
    }
    .hb-pos-cart {
        position: sticky;
        top: 80px;
    }
    .hb-pos-method-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }
    @media (min-width: 640px) {
        .hb-pos-method-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }
    .hb-pos-method-card {
        display: flex;
        flex-direction: column;
        gap: 4px;
        padding: 12px 14px;
        border-radius: 12px;
        border: 1px solid var(--hb-border);
        background: var(--hb-surface-subtle);
        color: var(--hb-ink);
        text-align: left;
        cursor: pointer;
        transition: all 0.15s var(--hb-ease);
    }
    .hb-pos-method-card:hover {
        border-color: var(--hb-crimson);
    }
    .hb-pos-method-card.is-active {
        border-color: var(--hb-crimson);
        background: var(--hb-crimson-soft);
        color: var(--hb-crimson-text);
    }
    .hb-pos-customer-card {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 14px;
        border-radius: 12px;
        border: 1px solid var(--hb-border);
        background: var(--hb-surface-subtle);
        cursor: pointer;
        text-align: left;
        width: 100%;
        transition: all 0.15s var(--hb-ease);
    }
    .hb-pos-customer-card:hover {
        border-color: var(--hb-crimson);
    }
    .hb-pos-customer-card.is-active {
        border-color: var(--hb-crimson);
        background: var(--hb-crimson-soft);
    }

    /* =========================================================================
       Universal Dark-Mode Readability Layer for Legacy / Custom Filament Pages
       Ensures pages using Tailwind light utilities (bg-white, bg-gray-50,
       text-gray-900, native inputs/selects) remain crisp & readable in dark mode.
       ========================================================================= */
    .dark .fi-page .bg-white:not(.fi-btn) {
        background-color: var(--hb-surface) !important;
        color: var(--hb-ink);
    }
    .dark .fi-page .bg-gray-50,
    .dark .fi-page .bg-slate-50 {
        background-color: var(--hb-surface-subtle) !important;
    }
    .dark .fi-page .bg-gray-100,
    .dark .fi-page .bg-slate-100 {
        background-color: var(--hb-surface-hover) !important;
    }
    .dark .fi-page .bg-red-50,
    .dark .fi-page .bg-rose-50 {
        background-color: var(--hb-crimson-soft) !important;
    }
    .dark .fi-page .bg-amber-50,
    .dark .fi-page .bg-yellow-50 {
        background-color: var(--hb-amber-bg) !important;
    }
    .dark .fi-page .bg-emerald-50,
    .dark .fi-page .bg-green-50 {
        background-color: var(--hb-emerald-bg) !important;
    }
    .dark .fi-page .bg-blue-50,
    .dark .fi-page .bg-indigo-50 {
        background-color: var(--hb-blue-bg) !important;
    }

    .dark .fi-page .text-gray-950,
    .dark .fi-page .text-gray-900,
    .dark .fi-page .text-gray-800,
    .dark .fi-page .text-slate-900,
    .dark .fi-page .text-slate-800 {
        color: var(--hb-ink) !important;
    }
    .dark .fi-page .text-gray-700,
    .dark .fi-page .text-gray-600,
    .dark .fi-page .text-slate-700,
    .dark .fi-page .text-slate-600 {
        color: var(--hb-ink-secondary) !important;
    }
    .dark .fi-page .text-gray-500,
    .dark .fi-page .text-slate-500 {
        color: var(--hb-ink-muted) !important;
    }
    .dark .fi-page .text-red-900,
    .dark .fi-page .text-red-800,
    .dark .fi-page .text-red-700 {
        color: var(--hb-crimson-text) !important;
    }
    .dark .fi-page .text-amber-900,
    .dark .fi-page .text-amber-800,
    .dark .fi-page .text-amber-700,
    .dark .fi-page .text-yellow-800 {
        color: var(--hb-amber-text) !important;
    }
    .dark .fi-page .text-emerald-900,
    .dark .fi-page .text-emerald-800,
    .dark .fi-page .text-emerald-700,
    .dark .fi-page .text-green-800,
    .dark .fi-page .text-green-700 {
        color: var(--hb-emerald-text) !important;
    }
    .dark .fi-page .text-blue-900,
    .dark .fi-page .text-blue-800,
    .dark .fi-page .text-blue-700 {
        color: var(--hb-blue-text) !important;
    }

    .dark .fi-page .border-gray-100,
    .dark .fi-page .border-gray-200,
    .dark .fi-page .border-gray-300,
    .dark .fi-page .border-slate-200,
    .dark .fi-page .border-b,
    .dark .fi-page .border-t,
    .dark .fi-page .border {
        border-color: var(--hb-border) !important;
    }
    .dark .fi-page .divide-gray-100 > :not([hidden]) ~ :not([hidden]),
    .dark .fi-page .divide-gray-200 > :not([hidden]) ~ :not([hidden]) {
        border-color: var(--hb-border) !important;
    }

    .dark .fi-page input:not([type="checkbox"]):not([type="radio"]):not([type="file"]):not(.fi-input),
    .dark .fi-page select:not(.fi-select-input),
    .dark .fi-page textarea:not(.fi-input) {
        background-color: var(--hb-surface-subtle) !important;
        color: var(--hb-ink) !important;
        border-color: var(--hb-border-strong) !important;
        color-scheme: dark;
    }
    .dark .fi-page select option {
        background-color: #141922;
        color: #f1f5f9;
    }
    .dark .fi-page table:not(.fi-ta-table) thead th {
        color: var(--hb-ink-secondary);
    }
    .dark .fi-page table:not(.fi-ta-table) tbody td {
        color: var(--hb-ink);
    }
</style>
