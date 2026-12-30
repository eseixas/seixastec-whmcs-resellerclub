{literal}<style>
.rc-wrap {
    --rc-primary: #2b6cb0;
    --rc-primary-hover: #235893;
    --rc-primary-soft: #ebf4ff;
    --rc-primary-border: #bee3f8;
    --rc-success: #2f855a;
    --rc-success-bg: #f0fff4;
    --rc-success-border: #c6f6d5;
    --rc-warn: #c05621;
    --rc-warn-bar: #dd6b20;
    --rc-warn-bg: #fffaf0;
    --rc-warn-border: #fbd38d;
    --rc-danger: #c53030;
    --rc-danger-hover: #9b2c2c;
    --rc-danger-bg: #fff5f5;
    --rc-danger-border: #fed7d7;
    --rc-info: #2b6cb0;
    --rc-info-bg: #ebf8ff;
    --rc-info-border: #bee3f8;
    --rc-text: #1a202c;
    --rc-text-muted: #4a5568;
    --rc-text-subtle: #64748b;
    --rc-bg: #ffffff;
    --rc-surface: #f7fafc;
    --rc-surface-hover: #f1f5f9;
    --rc-border: #e2e8f0;
    --rc-border-strong: #cbd5e1;
    --rc-radius: 10px;
    --rc-radius-sm: 6px;
    --rc-shadow-sm: 0 1px 2px rgba(15, 23, 42, 0.05);
    --rc-shadow-md: 0 10px 25px -5px rgba(15, 23, 42, 0.12), 0 4px 10px -4px rgba(15, 23, 42, 0.08);
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    color: var(--rc-text);
    line-height: 1.45;
    font-size: 14px;
    max-width: 100%;
    box-sizing: border-box;
    text-align: left;
}
.rc-wrap *, .rc-wrap *::before, .rc-wrap *::after {
    box-sizing: border-box;
}
.rc-wrap .rc-sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}
.rc-wrap :focus-visible {
    outline: 2px solid var(--rc-primary);
    outline-offset: 2px;
}

/* Controle de progressivo JS vs sem JS */
.rc-wrap [hidden] { display: none !important; }
.rc-wrap:not(.rc-js) .rc-js-only { display: none; }
.rc-wrap.rc-js .rc-nojs-only { display: none !important; }
.rc-wrap.rc-js .rc-js-flex { display: inline-flex; flex-wrap: wrap; gap: 10px; justify-content: center; }

/* Alertas */
.rc-alert {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    border-radius: var(--rc-radius-sm);
    border: 1px solid var(--rc-border);
    margin-bottom: 16px;
    font-size: 14px;
    line-height: 1.45;
    position: relative;
}
.rc-alert-icon {
    flex: 0 0 18px;
    width: 18px;
    height: 18px;
    margin-top: 2px;
}
.rc-alert-body { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
.rc-alert-success { background: var(--rc-success-bg); border-color: var(--rc-success-border); color: #22543d; }
.rc-alert-warning { background: var(--rc-warn-bg); border-color: var(--rc-warn-border); color: #7b341e; }
.rc-alert-danger  { background: var(--rc-danger-bg); border-color: var(--rc-danger-border); color: #742a2a; }
.rc-alert-info    { background: var(--rc-info-bg); border-color: var(--rc-info-border); color: #2a4365; }
.rc-alert-close {
    background: transparent;
    border: 0;
    color: inherit;
    opacity: 0.7;
    cursor: pointer;
    padding: 2px 6px;
    font-size: 18px;
    line-height: 1;
    border-radius: 4px;
}
.rc-alert-close:hover { opacity: 1; background: rgba(0, 0, 0, 0.05); }

/* Botões */
.rc-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 600;
    line-height: 1.2;
    padding: 8px 14px;
    min-height: 36px;
    border-radius: var(--rc-radius-sm);
    border: 1px solid transparent;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
    text-align: center;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease;
    vertical-align: middle;
}
.rc-btn:hover { text-decoration: none; }
.rc-btn:disabled, .rc-btn[aria-disabled="true"] {
    opacity: 0.58;
    cursor: not-allowed;
}
.rc-btn svg { width: 15px; height: 15px; flex-shrink: 0; }
.rc-btn-sm { padding: 5px 10px; min-height: 32px; font-size: 12.5px; font-weight: 500; }
.rc-btn-icon { padding: 6px; min-width: 34px; min-height: 34px; }
.rc-btn-primary { background: var(--rc-primary); border-color: var(--rc-primary); color: #ffffff; }
.rc-btn-primary:hover:not(:disabled) { background: var(--rc-primary-hover); border-color: var(--rc-primary-hover); color: #ffffff; }
.rc-btn-secondary { background: #ffffff; border-color: var(--rc-border-strong); color: var(--rc-text); }
.rc-btn-secondary:hover:not(:disabled) { background: var(--rc-surface); border-color: #94a3b8; color: var(--rc-text); }
.rc-btn-ghost { background: transparent; border-color: transparent; color: var(--rc-text-muted); }
.rc-btn-ghost:hover:not(:disabled) { background: var(--rc-surface-hover); color: var(--rc-text); }
.rc-btn-warn { background: var(--rc-warn-bar); border-color: var(--rc-warn-bar); color: #ffffff; }
.rc-btn-warn:hover:not(:disabled) { background: var(--rc-warn); border-color: var(--rc-warn); color: #ffffff; }
.rc-btn-success { background: #38a169; border-color: #38a169; color: #ffffff; }
.rc-btn-success:hover:not(:disabled) { background: var(--rc-success); border-color: var(--rc-success); color: #ffffff; }
.rc-btn-danger { background: var(--rc-danger); border-color: var(--rc-danger); color: #ffffff; }
.rc-btn-danger:hover:not(:disabled) { background: var(--rc-danger-hover); border-color: var(--rc-danger-hover); color: #ffffff; }

/* Painel hospedagem */
.rc-hosting-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 16px;
    background: var(--rc-surface);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius);
    margin-bottom: 16px;
}
.rc-hosting-meta {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    color: var(--rc-text-muted);
}

/* Cabeçalho de e-mail */
.rc-hero {
    background: var(--rc-bg);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius);
    padding: 18px 20px;
    margin-bottom: 18px;
    box-shadow: var(--rc-shadow-sm);
}
.rc-hero-top {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
}
.rc-hero-title-wrap { min-width: 0; flex: 1 1 260px; }
.rc-eyebrow {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--rc-primary);
    margin: 0 0 2px;
}
.rc-domain {
    font-size: 20px;
    font-weight: 700;
    color: var(--rc-text);
    margin: 0;
    line-height: 1.25;
    overflow-wrap: anywhere;
}
.rc-hero-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 14px;
    margin-top: 8px;
    font-size: 13px;
    color: var(--rc-text-muted);
}
.rc-meta-item {
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.rc-meta-item svg { width: 14px; height: 14px; color: var(--rc-text-subtle); flex-shrink: 0; }
.rc-hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
}
.rc-quota-summary {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid var(--rc-border);
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px 18px;
}
.rc-quota-bar-wrap {
    flex: 1 1 260px;
    min-width: 200px;
}
.rc-quota-label {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 8px;
    font-size: 13px;
    margin-bottom: 6px;
}
.rc-quota-label strong { color: var(--rc-text); font-weight: 600; }
.rc-quota-hint { font-size: 12px; color: var(--rc-text-subtle); }
.rc-progress {
    height: 7px;
    background: #edf2f7;
    border-radius: 999px;
    overflow: hidden;
    width: 100%;
}
.rc-progress-fill {
    height: 100%;
    border-radius: 999px;
    background: var(--rc-primary);
    transition: width 0.2s ease;
}
.rc-progress-fill.rc-meter-warn { background: var(--rc-warn-bar); }
.rc-progress-fill.rc-meter-danger { background: var(--rc-danger); }
.rc-progress-fill.rc-meter-full { background: var(--rc-warn-bar); }

/* Filtro rápido */
.rc-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 14px;
}
.rc-search {
    position: relative;
    flex: 1 1 240px;
    max-width: 340px;
}
.rc-search svg {
    position: absolute;
    left: 10px;
    top: 50%;
    transform: translateY(-50%);
    width: 15px;
    height: 15px;
    color: var(--rc-text-subtle);
    pointer-events: none;
}
.rc-search input {
    width: 100%;
    padding: 7px 12px 7px 32px;
    border: 1px solid var(--rc-border-strong);
    border-radius: var(--rc-radius-sm);
    font-size: 13.5px;
    color: var(--rc-text);
    background: #fff;
    min-height: 36px;
}
.rc-search input:focus {
    outline: none;
    border-color: var(--rc-primary);
    box-shadow: 0 0 0 3px rgba(43, 108, 176, 0.14);
}
.rc-search-count { font-size: 12.5px; color: var(--rc-text-subtle); }

/* Seções de lista */
.rc-section {
    background: var(--rc-bg);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius);
    margin-bottom: 18px;
    box-shadow: var(--rc-shadow-sm);
}
.rc-section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 18px;
    border-bottom: 1px solid var(--rc-border);
    background: var(--rc-surface);
    border-top-left-radius: var(--rc-radius);
    border-top-right-radius: var(--rc-radius);
}
.rc-section-title {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 14px;
    font-weight: 700;
    color: var(--rc-text);
    margin: 0;
}
.rc-section-title svg { width: 16px; height: 16px; color: var(--rc-primary); }
.rc-count-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 7px;
    font-size: 11.5px;
    font-weight: 600;
    border-radius: 999px;
    background: var(--rc-primary-soft);
    color: var(--rc-primary);
}
.rc-section-sub { font-size: 12px; color: var(--rc-text-subtle); }

/* Linhas compactas */
.rc-list { list-style: none; margin: 0; padding: 0; }
.rc-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px 14px;
    padding: 13px 18px;
    border-bottom: 1px solid var(--rc-border);
    transition: background-color 0.12s ease;
    position: relative;
}
.rc-row:last-child { border-bottom: 0; border-bottom-left-radius: var(--rc-radius); border-bottom-right-radius: var(--rc-radius); }
.rc-row:hover { background: #fbfdff; }
.rc-row-suspended { background: #fcfcfd; }
.rc-row-suspended .rc-row-email { color: var(--rc-text-muted); }

.rc-avatar {
    flex: 0 0 36px;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    font-weight: 700;
    text-transform: uppercase;
    background: var(--rc-primary-soft);
    color: var(--rc-primary);
    border: 1px solid var(--rc-primary-border);
}
.rc-avatar-fwd { background: #f1f5f9; color: #475569; border-color: #cbd5e1; }
.rc-avatar-suspended { background: var(--rc-warn-bg); color: var(--rc-warn); border-color: var(--rc-warn-border); }
.rc-avatar-unknown { background: #f1f5f9; color: #4a5568; border-color: #cbd5e1; border-style: dashed; }

.rc-row-main {
    flex: 1 1 220px;
    min-width: 0;
}
.rc-row-title {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px 8px;
}
.rc-row-email {
    font-weight: 600;
    font-size: 14px;
    color: var(--rc-text);
    overflow-wrap: anywhere;
    word-break: break-word;
}
.rc-row-sub {
    margin-top: 4px;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 6px;
    font-size: 12.5px;
    color: var(--rc-text-muted);
}

/* Badges de situação */
.rc-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 11.5px;
    font-weight: 600;
    line-height: 1.4;
    white-space: nowrap;
    border: 1px solid transparent;
}
.rc-badge-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
.rc-badge-active { background: var(--rc-success-bg); color: #22543d; border-color: var(--rc-success-border); }
.rc-badge-suspended { background: var(--rc-warn-bg); color: #9c4221; border-color: var(--rc-warn-border); }
.rc-badge-pending { background: var(--rc-info-bg); color: #2c5282; border-color: var(--rc-info-border); }
.rc-badge-unknown { background: #f1f5f9; color: #334155; border-color: #cbd5e1; border-style: dashed; }

/* Etiquetas de destino */
.rc-chip-list {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 5px;
    margin-top: 4px;
}
.rc-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: var(--rc-surface);
    border: 1px solid var(--rc-border);
    color: var(--rc-text-muted);
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 12px;
    max-width: 100%;
    overflow-wrap: anywhere;
}
.rc-chip-accent {
    background: var(--rc-primary-soft);
    border-color: var(--rc-primary-border);
    color: var(--rc-primary);
    font-weight: 500;
}

/* Uso de espaço por linha */
.rc-row-quota {
    flex: 0 0 176px;
    min-width: 140px;
}
.rc-row-quota-top {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 6px;
    font-size: 12px;
    color: var(--rc-text-muted);
    margin-bottom: 4px;
}
.rc-row-quota-pct { font-weight: 700; color: var(--rc-text); font-variant-numeric: tabular-nums; }
.rc-row-quota-warn .rc-row-quota-pct { color: var(--rc-warn); }
.rc-row-quota-danger .rc-row-quota-pct { color: var(--rc-danger); }
.rc-quota-flag {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    font-size: 11px;
    font-weight: 600;
    margin-top: 3px;
}
.rc-quota-flag-warn { color: var(--rc-warn); }
.rc-quota-flag-danger { color: var(--rc-danger); }
.rc-quota-na { font-size: 12px; color: var(--rc-text-subtle); }

/* Ações da linha */
.rc-row-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 6px;
    flex-shrink: 0;
    margin-left: auto;
    min-width: 138px;
}

/* Menu dropdown acessível */
.rc-menu-wrap { position: relative; display: inline-block; }
.rc-menu {
    position: absolute;
    right: 0;
    top: calc(100% + 4px);
    min-width: 215px;
    background: #ffffff;
    border: 1px solid var(--rc-border);
    border-radius: 8px;
    box-shadow: var(--rc-shadow-md);
    padding: 5px;
    z-index: 40;
    list-style: none;
    margin: 0;
}
.rc-menu[hidden] { display: none; }
.rc-menu-item {
    display: flex;
    align-items: center;
    gap: 9px;
    width: 100%;
    text-align: left;
    background: transparent;
    border: 0;
    padding: 8px 10px;
    border-radius: 5px;
    font-family: inherit;
    font-size: 13px;
    font-weight: 500;
    color: var(--rc-text);
    cursor: pointer;
    line-height: 1.3;
}
.rc-menu-item svg { width: 15px; height: 15px; color: var(--rc-text-subtle); flex-shrink: 0; }
.rc-menu-item:hover, .rc-menu-item:focus-visible {
    background: var(--rc-surface-hover);
    color: var(--rc-primary);
    outline: none;
}
.rc-menu-item:hover svg, .rc-menu-item:focus-visible svg { color: var(--rc-primary); }
.rc-menu-item-warn:hover, .rc-menu-item-warn:focus-visible { background: var(--rc-warn-bg); color: var(--rc-warn); }
.rc-menu-item-warn:hover svg, .rc-menu-item-warn:focus-visible svg { color: var(--rc-warn); }
.rc-menu-item-success:hover, .rc-menu-item-success:focus-visible { background: var(--rc-success-bg); color: var(--rc-success); }
.rc-menu-item-success:hover svg, .rc-menu-item-success:focus-visible svg { color: var(--rc-success); }
.rc-menu-item-danger { color: var(--rc-danger); }
.rc-menu-item-danger svg { color: var(--rc-danger); }
.rc-menu-item-danger:hover, .rc-menu-item-danger:focus-visible { background: var(--rc-danger-bg); color: var(--rc-danger-hover); }
.rc-menu-item-danger:hover svg, .rc-menu-item-danger:focus-visible svg { color: var(--rc-danger-hover); }
.rc-menu-sep { height: 1px; background: var(--rc-border); margin: 4px 6px; }
.rc-menu-meta {
    margin-left: auto;
    font-size: 11px;
    font-weight: 600;
    color: var(--rc-text-subtle);
    background: var(--rc-surface);
    padding: 1px 6px;
    border-radius: 999px;
}

/* Estados vazios / erro / restrito */
.rc-state-card {
    background: var(--rc-bg);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius);
    padding: 36px 24px;
    text-align: center;
    margin-bottom: 18px;
}
.rc-state-icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    margin: 0 auto 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--rc-primary-soft);
    color: var(--rc-primary);
}
.rc-state-icon svg { width: 22px; height: 22px; }
.rc-state-icon-warn { background: var(--rc-warn-bg); color: var(--rc-warn); }
.rc-state-icon-muted { background: #f1f5f9; color: #475569; }
.rc-state-title { font-size: 16px; font-weight: 700; color: var(--rc-text); margin: 0 0 6px; }
.rc-state-text { font-size: 13.5px; color: var(--rc-text-muted); max-width: 440px; margin: 0 auto 16px; }
.rc-section-empty {
    padding: 20px 18px;
    font-size: 13px;
    color: var(--rc-text-subtle);
    text-align: center;
}

/* Fallback sem JS (<details>) */
.rc-nojs-block {
    margin-top: 10px;
    width: 100%;
    border-top: 1px dashed var(--rc-border);
    padding-top: 10px;
}
.rc-nojs-block summary { cursor: pointer; list-style: none; display: inline-flex; }
.rc-nojs-block summary::-webkit-details-marker { display: none; }
.rc-nojs-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 14px;
    margin-top: 12px;
    padding: 14px;
    background: var(--rc-surface);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius-sm);
}
.rc-nojs-panel {
    background: #fff;
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius-sm);
    padding: 12px 14px;
}
.rc-nojs-panel h5 { font-size: 13.5px; font-weight: 700; margin: 0 0 8px; }
.rc-nojs-create {
    margin-bottom: 14px;
    background: var(--rc-bg);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius);
    padding: 12px 16px;
}
.rc-nojs-create summary { cursor: pointer; font-weight: 600; color: var(--rc-primary); }
.rc-nojs-create form { margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--rc-border); }

/* DNS recolhido por padrão */
.rc-dns-card {
    background: var(--rc-bg);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius);
    margin-top: 18px;
}
.rc-dns-summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 13px 18px;
    cursor: pointer;
    list-style: none;
    user-select: none;
    border-radius: var(--rc-radius);
}
.rc-dns-summary::-webkit-details-marker { display: none; }
.rc-dns-summary:hover { background: var(--rc-surface); }
.rc-dns-summary-left {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--rc-text-muted);
}
.rc-dns-summary-left svg { width: 16px; height: 16px; color: var(--rc-text-subtle); }
.rc-dns-chevron {
    width: 16px;
    height: 16px;
    color: var(--rc-text-subtle);
    transition: transform 0.18s ease;
    flex-shrink: 0;
}
.rc-dns-card[open] .rc-dns-chevron { transform: rotate(180deg); }
.rc-dns-body {
    border-top: 1px solid var(--rc-border);
    padding: 14px 18px 18px;
}
.rc-dns-intro { font-size: 13px; color: var(--rc-text-muted); margin: 0 0 12px; }
.rc-dns-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; border: 1px solid var(--rc-border); border-radius: var(--rc-radius-sm); }
.rc-dns-table { width: 100%; border-collapse: collapse; font-size: 13px; background: #fff; }
.rc-dns-table th, .rc-dns-table td { padding: 9px 12px; text-align: left; border-bottom: 1px solid var(--rc-border); vertical-align: middle; }
.rc-dns-table thead th { background: var(--rc-surface); font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--rc-text-muted); }
.rc-dns-table tbody tr:last-child td { border-bottom: 0; }
.rc-dns-type {
    display: inline-block;
    padding: 2px 7px;
    font-size: 11px;
    font-weight: 700;
    border-radius: 4px;
    background: var(--rc-primary-soft);
    color: var(--rc-primary);
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
}
.rc-mono {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 12.5px;
    overflow-wrap: anywhere;
    word-break: break-word;
}
.rc-dns-val-cell {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}

/* Modal próprio (sem depender da versão de Bootstrap JS) */
.rc-modal-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.52);
    z-index: 1050;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    overflow-y: auto;
}
.rc-modal-backdrop[hidden] { display: none !important; }
.rc-modal-dialog {
    background: #ffffff;
    border-radius: 12px;
    width: 100%;
    max-width: 480px;
    max-height: calc(100vh - 32px);
    display: flex;
    flex-direction: column;
    box-shadow: 0 20px 50px -12px rgba(15, 23, 42, 0.28);
    overflow: hidden;
    animation: rc-modal-in 0.16s ease-out;
}
.rc-modal-dialog-wide { max-width: 520px; }
@keyframes rc-modal-in {
    from { opacity: 0; transform: translateY(8px) scale(0.985); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
.rc-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 16px 20px;
    border-bottom: 1px solid var(--rc-border);
}
.rc-modal-header-danger { background: var(--rc-danger-bg); border-bottom-color: var(--rc-danger-border); }
.rc-modal-header-warn { background: var(--rc-warn-bg); border-bottom-color: var(--rc-warn-border); }
.rc-modal-title-wrap { display: flex; align-items: center; gap: 9px; min-width: 0; }
.rc-modal-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: var(--rc-primary-soft);
    color: var(--rc-primary);
    flex-shrink: 0;
}
.rc-modal-icon svg { width: 16px; height: 16px; }
.rc-modal-icon-danger { background: #fed7d7; color: var(--rc-danger); }
.rc-modal-icon-warn { background: #feebc8; color: var(--rc-warn); }
.rc-modal-icon-success { background: var(--rc-success-border); color: var(--rc-success); }
.rc-modal-title { font-size: 16px; font-weight: 700; color: var(--rc-text); margin: 0; line-height: 1.3; }
.rc-modal-close {
    background: transparent;
    border: 0;
    color: var(--rc-text-muted);
    cursor: pointer;
    width: 32px;
    height: 32px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    line-height: 1;
    flex-shrink: 0;
}
.rc-modal-close:hover { background: rgba(15, 23, 42, 0.06); color: var(--rc-text); }
.rc-modal-body {
    padding: 18px 20px;
    overflow-y: auto;
    font-size: 14px;
    color: var(--rc-text);
}
.rc-modal-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 8px;
    padding: 14px 20px;
    border-top: 1px solid var(--rc-border);
    background: var(--rc-surface);
}
.rc-account-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 11px;
    background: var(--rc-surface);
    border: 1px solid var(--rc-border);
    border-radius: 6px;
    font-size: 13px;
    font-weight: 600;
    color: var(--rc-text);
    margin-bottom: 14px;
    max-width: 100%;
    overflow-wrap: anywhere;
}
.rc-account-pill-danger { background: var(--rc-danger-bg); border-color: var(--rc-danger-border); color: #742a2a; }

/* Formulários nos modais */
.rc-field { margin-bottom: 14px; }
.rc-field:last-child { margin-bottom: 0; }
.rc-field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.rc-label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: var(--rc-text);
    margin-bottom: 5px;
}
.rc-input {
    display: block;
    width: 100%;
    padding: 8px 11px;
    min-height: 38px;
    font-family: inherit;
    font-size: 14px;
    line-height: 1.4;
    color: var(--rc-text);
    background: #fff;
    border: 1px solid var(--rc-border-strong);
    border-radius: var(--rc-radius-sm);
    transition: border-color 0.14s ease, box-shadow 0.14s ease;
}
.rc-input:focus {
    outline: none;
    border-color: var(--rc-primary);
    box-shadow: 0 0 0 3px rgba(43, 108, 176, 0.16);
}
.rc-input-danger:focus {
    border-color: var(--rc-danger);
    box-shadow: 0 0 0 3px rgba(197, 48, 48, 0.16);
}
.rc-input-group {
    display: flex;
    flex-wrap: wrap;
    align-items: stretch;
    width: 100%;
    background: #ffffff;
    border: 1px solid var(--rc-border-strong);
    border-radius: var(--rc-radius-sm);
    overflow: hidden;
    transition: border-color 0.14s ease, box-shadow 0.14s ease;
}
.rc-input-group:focus-within {
    border-color: var(--rc-primary);
    box-shadow: 0 0 0 3px rgba(43, 108, 176, 0.16);
}
.rc-input-group .rc-input {
    border: 0;
    border-radius: 0;
    box-shadow: none;
    flex: 1 1 115px;
    min-width: 115px;
    width: auto;
}
.rc-input-group .rc-input:focus {
    box-shadow: none;
}
.rc-input-suffix {
    display: flex;
    align-items: center;
    flex: 0 0 auto;
    max-width: calc(100% + 1px);
    min-width: 0;
    padding: 7px 11px;
    background: var(--rc-surface);
    border-left: 1px solid var(--rc-border);
    border-top: 1px solid var(--rc-border);
    margin-left: -1px;
    margin-top: -1px;
    font-size: 13px;
    line-height: 1.3;
    color: var(--rc-text-muted);
    overflow-wrap: anywhere;
    box-shadow: 120px 0 0 var(--rc-surface), 240px 0 0 var(--rc-surface), 120px -1px 0 var(--rc-border), 240px -1px 0 var(--rc-border);
}
.rc-pwd-wrap { position: relative; }
.rc-pwd-wrap .rc-input { padding-right: 40px; }
.rc-pwd-toggle {
    position: absolute;
    right: 4px;
    top: 50%;
    transform: translateY(-50%);
    background: transparent;
    border: 0;
    color: var(--rc-text-subtle);
    cursor: pointer;
    width: 32px;
    height: 32px;
    border-radius: 4px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.rc-pwd-toggle:hover { color: var(--rc-text); background: var(--rc-surface-hover); }
.rc-pwd-toggle svg { width: 16px; height: 16px; }
.rc-help { display: block; font-size: 12px; color: var(--rc-text-subtle); margin-top: 4px; }
.rc-field-error { display: block; font-size: 12px; font-weight: 600; color: var(--rc-danger); margin-top: 4px; }

/* Etiquetas removíveis no modal de encaminhamento */
.rc-tag-area {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    padding: 10px 12px;
    background: var(--rc-surface);
    border: 1px solid var(--rc-border);
    border-radius: var(--rc-radius-sm);
    min-height: 46px;
    align-items: center;
    margin-bottom: 14px;
}
.rc-tag-form { display: inline-flex; margin: 0; }
.rc-tag {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: #fff;
    border: 1px solid var(--rc-border-strong);
    border-radius: 999px;
    padding: 3px 4px 3px 10px;
    font-size: 12.5px;
    color: var(--rc-text);
    max-width: 100%;
    overflow-wrap: anywhere;
}
.rc-tag-locked { padding-right: 10px; }
.rc-tag-remove {
    background: transparent;
    border: 0;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--rc-text-subtle);
    cursor: pointer;
    font-size: 15px;
    line-height: 1;
    padding: 0;
}
.rc-tag-remove:hover:not(:disabled) { background: var(--rc-danger-bg); color: var(--rc-danger); }
.rc-tag-remove:disabled { opacity: 0.4; cursor: not-allowed; }
.rc-divider-text {
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--rc-text-subtle);
    margin: 0 0 8px;
}

/* Spinner para estado enviando */
.rc-spinner {
    width: 14px;
    height: 14px;
    border: 2px solid currentColor;
    border-right-color: transparent;
    border-radius: 50%;
    display: inline-block;
    animation: rc-spin 0.65s linear infinite;
}
@keyframes rc-spin {
    to { transform: rotate(360deg); }
}

.rc-modal-open { overflow: hidden; }

/* Responsivo mobile (<= 640px / 375px) */
@media (max-width: 640px) {
    .rc-hero { padding: 15px; }
    .rc-hero-actions { width: 100%; flex-direction: column; align-items: stretch; gap: 10px; }
    .rc-hero-actions .rc-btn { width: 100%; min-height: 42px; }
    .rc-quota-label { flex-direction: column; align-items: flex-start; gap: 2px; }
    .rc-section-head { padding: 11px 14px; }
    .rc-row { padding: 13px 14px; gap: 10px; }
    .rc-avatar { flex: 0 0 32px; width: 32px; height: 32px; font-size: 12px; }
    .rc-row-main { flex: 1 1 calc(100% - 46px); }
    .rc-row-quota { flex: 1 1 100%; margin-left: 42px; }
    .rc-row-actions { width: 100%; min-width: 0; margin-left: 0; padding-top: 4px; justify-content: flex-end; }
    .rc-row-actions .rc-btn-webmail { flex: 1 1 auto; min-height: 38px; }
    .rc-row-actions .rc-btn-icon { min-width: 38px; min-height: 38px; }
    .rc-field-row { grid-template-columns: 1fr; }
    .rc-search { max-width: 100%; }
    .rc-modal-backdrop { padding: 10px; align-items: flex-end; }
    .rc-modal-dialog { max-height: calc(100vh - 20px); border-radius: 12px; }
    .rc-modal-header { padding: 14px 16px; }
    .rc-modal-body { padding: 15px 16px; }
    .rc-modal-footer { padding: 12px 16px; }
    .rc-modal-footer .rc-btn { flex: 1 1 auto; min-height: 42px; }
    .rc-dns-summary { padding: 12px 14px; }
    .rc-dns-body { padding: 12px 14px 14px; }
    .rc-dns-val-cell { flex-direction: column; align-items: flex-start; gap: 6px; }
}

@media (prefers-reduced-motion: reduce) {
    .rc-wrap *, .rc-wrap *::before, .rc-wrap *::after {
        transition: none !important;
        animation: none !important;
    }
    .rc-spinner {
        border-right-color: currentColor;
        border-style: dotted;
    }
}
</style>{/literal}

<div class="rc-wrap" id="rc-app">
{if $aviso}
    <div class="rc-alert rc-alert-{$aviso[0]|escape}" role="{if $aviso[0] == 'danger' || $aviso[0] == 'warning'}alert{else}status{/if}" aria-live="polite">
        <span class="rc-alert-icon" aria-hidden="true">
            {if $aviso[0] == 'success'}
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
            {elseif $aviso[0] == 'danger'}
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>
            {elseif $aviso[0] == 'warning'}
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
            {else}
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
            {/if}
        </span>
        <div class="rc-alert-body">{$aviso[1]|escape}</div>
        <button type="button" class="rc-alert-close rc-js-only" data-rc-dismiss-alert aria-label="Fechar aviso">&times;</button>
    </div>
{/if}

{if $indisponivel}
    <div class="rc-alert rc-alert-warning" role="alert">
        <span class="rc-alert-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
        </span>
        <div class="rc-alert-body">Os dados do serviço não estão disponíveis agora. Tente de novo em instantes.</div>
    </div>
{/if}

{if $painel && $ativo && !$indisponivel}
    <div class="rc-hosting-bar">
        <div class="rc-hosting-meta">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8"/><path d="M12 17v4"/></svg>
            <span>{if $expira}Válido até {$expira|escape}{else}Gerencie os recursos deste serviço no painel.{/if}</span>
        </div>
        <form method="post" action="clientarea.php?action=productdetails" target="_blank" rel="noopener">
            {$campo_token nofilter}
            <input type="hidden" name="id" value="{$servico}">
            <input type="hidden" name="modop" value="custom">
            <input type="hidden" name="a" value="painel">
            <button type="submit" class="btn btn-primary rc-btn rc-btn-primary">Abrir painel de gerenciamento</button>
        </form>
    </div>
{elseif $expira && !$email}
    <p class="rc-meta-item" style="margin-bottom: 14px;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg>
        Válido até {$expira|escape}
    </p>
{/if}

{if $email}
    {if $email.estado == 'restrito'}
        <div class="rc-state-card" role="status">
            <div class="rc-state-icon rc-state-icon-muted" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </div>
            <h3 class="rc-state-title">Acesso restrito</h3>
            <p class="rc-state-text">Só o titular da conta vê e gerencia as contas de e-mail.{if $expira} Este serviço é válido até {$expira|escape}.{/if}</p>
        </div>
    {elseif $email.estado == 'falha'}
        <div class="rc-state-card" role="alert">
            <div class="rc-state-icon rc-state-icon-warn" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
            </div>
            <h3 class="rc-state-title">Não foi possível carregar as contas de e-mail</h3>
            <p class="rc-state-text">A consulta ao servidor de e-mail falhou agora. Tente novamente em instantes.{if $expira} Válido até {$expira|escape}.{/if}</p>
            <a class="rc-btn rc-btn-secondary" href="clientarea.php?action=productdetails&amp;id={$servico}">Tentar novamente</a>
        </div>
    {else}
        {capture assign=campos}
            {$campo_token nofilter}
            <input type="hidden" name="id" value="{$servico}">
            <input type="hidden" name="modop" value="custom">
            <input type="hidden" name="a" value="email">
            <input type="hidden" name="chave" value="{$email.chave|escape}">
        {/capture}

        {assign var=rc_caixas_lista value=[]}
        {assign var=rc_encs_lista value=[]}
        {foreach $email.contas as $c}
            {if $c.caixa}
                {append var=rc_caixas_lista value=$c}
            {else}
                {append var=rc_encs_lista value=$c}
            {/if}
        {/foreach}
        {assign var=rc_tem_vaga value=($email.limite !== null && $email.caixas < $email.limite)}
        {assign var=rc_cheio value=($email.limite !== null && $email.caixas >= $email.limite)}
        {assign var=rc_uso_geral value=0}
        {if $email.limite !== null && $email.limite > 0}
            {assign var=rc_uso_geral value=($email.caixas * 100 / $email.limite)|round}
            {if $rc_uso_geral > 100}{assign var=rc_uso_geral value=100}{/if}
        {/if}

        {* Cabeçalho principal *}
        <div class="rc-hero">
            <div class="rc-hero-top">
                <div class="rc-hero-title-wrap">
                    <p class="rc-eyebrow">Contas de e-mail</p>
                    <h3 class="rc-domain">{$email.dominio|escape}</h3>
                    <div class="rc-hero-meta">
                        {if $email.limite === null}
                            <span class="rc-meta-item">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                                <span><strong>{$email.caixas}</strong> {if $email.caixas == 1}caixa em uso{else}caixas em uso{/if}</span>
                            </span>
                        {/if}
                        <span class="rc-meta-item">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 17 5-5-5-5"/><path d="M4 18v-2a4 4 0 0 1 4-4h12"/></svg>
                            <span><strong>{$rc_encs_lista|@count}</strong> {if $rc_encs_lista|@count == 1}encaminhamento{else}encaminhamentos{/if}</span>
                        </span>
                        {if $expira}
                            <span class="rc-meta-item">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg>
                                <span>Válido até <strong>{$expira|escape}</strong></span>
                            </span>
                        {/if}
                    </div>
                </div>
                <div class="rc-hero-actions rc-js-only">
                    {if $rc_tem_vaga}
                        <button type="button" class="rc-btn rc-btn-primary" data-rc-open-modal="criar">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
                            Criar caixa
                        </button>
                    {else}
                        <button type="button" class="rc-btn rc-btn-primary" disabled aria-disabled="true" title="{if $email.limite === null}Quantidade contratada não registrada{else}Todas as caixas contratadas estão em uso{/if}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
                            Criar caixa
                        </button>
                    {/if}
                    <button type="button" class="rc-btn rc-btn-secondary" data-rc-open-modal="encaminhar">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 17 5-5-5-5"/><path d="M4 18v-2a4 4 0 0 1 4-4h12"/></svg>
                        Criar encaminhamento
                    </button>
                </div>
            </div>

            {if $email.limite !== null}
                <div class="rc-quota-summary">
                    <div class="rc-quota-bar-wrap">
                        <div class="rc-quota-label">
                            <span><strong>{$email.caixas} de {$email.limite} caixas em uso</strong>{if $rc_cheio} · <span style="color: var(--rc-warn); font-weight: 600;">Limite atingido</span>{/if}</span>
                            <span class="rc-quota-hint">Encaminhamentos não ocupam vaga</span>
                        </div>
                        <div class="rc-progress" role="progressbar" aria-valuenow="{$email.caixas}" aria-valuemin="0" aria-valuemax="{$email.limite}" aria-label="Caixas em uso">
                            <div class="rc-progress-fill{if $rc_cheio} rc-meter-full{/if}" style="width: {$rc_uso_geral}%;"></div>
                        </div>
                    </div>
                </div>
            {/if}
        </div>

        {* Avisos de limite *}
        {if $email.limite === null}
            <div class="rc-alert rc-alert-info" role="status">
                <span class="rc-alert-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
                <div class="rc-alert-body">A quantidade de caixas contratadas não está registrada neste serviço. Fale com o suporte para criar outra caixa.</div>
            </div>
        {elseif $rc_cheio}
            <div class="rc-alert rc-alert-info" role="status">
                <span class="rc-alert-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                </span>
                <div class="rc-alert-body"><strong>Sem vaga para novas caixas.</strong> Todas as {$email.limite} caixas contratadas estão em uso. Para criar outra, contrate mais caixas para este serviço aqui na área do cliente, exclua uma caixa que não usa mais ou fale com o suporte.</div>
            </div>
        {/if}

        {* Formulários de criação sem JS *}
        <div class="rc-nojs-only">
            {if $rc_tem_vaga}
                <details class="rc-nojs-create">
                    <summary>Criar caixa de e-mail</summary>
                    <form method="post" action="clientarea.php?action=productdetails">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="criar">
                        <div class="rc-field">
                            <label class="rc-label" for="rc-criar-conta">Nome da conta</label>
                            <div class="rc-input-group">
                                <input id="rc-criar-conta" class="rc-input" type="text" name="nome_conta" autocapitalize="none" autocomplete="off" required>
                                <span class="rc-input-suffix">@{$email.dominio|escape}</span>
                            </div>
                        </div>
                        <div class="rc-field-row">
                            <div class="rc-field"><label class="rc-label" for="rc-criar-nome">Nome de quem usa</label><input id="rc-criar-nome" class="rc-input" type="text" name="nome" autocomplete="off" required></div>
                            <div class="rc-field"><label class="rc-label" for="rc-criar-sobrenome">Sobrenome</label><input id="rc-criar-sobrenome" class="rc-input" type="text" name="sobrenome" autocomplete="off" required></div>
                        </div>
                        <div class="rc-field"><label class="rc-label" for="rc-criar-aviso">E-mail para avisos</label><input id="rc-criar-aviso" class="rc-input" type="email" name="email_aviso" value="{$email.aviso_para|escape}" required><small class="rc-help">Um endereço que já funcione, diferente da conta nova.</small></div>
                        <div class="rc-field-row">
                            <div class="rc-field"><label class="rc-label" for="rc-criar-senha">Senha</label><input id="rc-criar-senha" class="rc-input" type="password" name="senha" autocomplete="new-password" required></div>
                            <div class="rc-field"><label class="rc-label" for="rc-criar-repetida">Repita a senha</label><input id="rc-criar-repetida" class="rc-input" type="password" name="senha_repetida" autocomplete="new-password" required></div>
                        </div>
                        <button type="submit" class="rc-btn rc-btn-primary">Criar caixa</button>
                    </form>
                </details>
            {/if}
            <details class="rc-nojs-create">
                <summary>Criar encaminhamento</summary>
                <form method="post" action="clientarea.php?action=productdetails">
                    {$campos nofilter}
                    <input type="hidden" name="operacao" value="encaminhar">
                    <p class="rc-help" style="margin-bottom: 10px;">Um endereço sem caixa própria: as mensagens vão só para os destinos.</p>
                    <div class="rc-field">
                        <label class="rc-label" for="rc-enc-conta">Nome da conta</label>
                        <div class="rc-input-group">
                            <input id="rc-enc-conta" class="rc-input" type="text" name="nome_conta" autocapitalize="none" autocomplete="off" required>
                            <span class="rc-input-suffix">@{$email.dominio|escape}</span>
                        </div>
                    </div>
                    <div class="rc-field"><label class="rc-label" for="rc-enc-destinos">Destinos</label><input id="rc-enc-destinos" class="rc-input" type="text" name="destinos" inputmode="email" autocapitalize="none" autocomplete="off" required><small class="rc-help">Separe vários endereços por vírgula.</small></div>
                    <button type="submit" class="rc-btn rc-btn-primary">Criar encaminhamento</button>
                </form>
            </details>
        </div>

        {if !$email.contas}
            <div class="rc-state-card">
                <div class="rc-state-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                </div>
                <h4 class="rc-state-title">Nenhuma conta criada ainda</h4>
                <p class="rc-state-text">
                    {if $rc_tem_vaga}
                        Crie sua primeira caixa de e-mail para começar a receber e enviar mensagens em <strong>@{$email.dominio|escape}</strong>, ou configure um encaminhamento.
                    {else}
                        Configure um encaminhamento para direcionar mensagens em <strong>@{$email.dominio|escape}</strong> para outro endereço.
                    {/if}
                </p>
                <div class="rc-js-only rc-js-flex">
                    {if $rc_tem_vaga}
                        <button type="button" class="rc-btn rc-btn-primary" data-rc-open-modal="criar">Criar primeira caixa</button>
                    {/if}
                    <button type="button" class="rc-btn rc-btn-secondary" data-rc-open-modal="encaminhar">Criar encaminhamento</button>
                </div>
            </div>
        {else}
            {if $email.contas|@count >= 5}
                <div class="rc-toolbar rc-js-only">
                    <div class="rc-search">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                        <input type="search" id="rc-filtro" placeholder="Filtrar por endereço ou destino..." aria-label="Filtrar contas de e-mail">
                    </div>
                    <span class="rc-search-count" id="rc-filtro-info" aria-live="polite"></span>
                </div>
            {/if}

            <div class="rc-state-card rc-js-only" id="rc-filtro-vazio" hidden>
                <p class="rc-state-title" style="font-size: 15px;">Nenhuma conta encontrada</p>
                <p class="rc-state-text" style="margin-bottom: 12px;">Tente outro trecho de endereço ou destino.</p>
                <button type="button" class="rc-btn rc-btn-secondary rc-btn-sm" id="rc-filtro-limpar">Limpar filtro</button>
            </div>

            {* Seção 1: Caixas de e-mail *}
            <section class="rc-section" aria-labelledby="rc-sec-caixas-title" data-rc-section="caixas">
                <div class="rc-section-head">
                    <h4 class="rc-section-title" id="rc-sec-caixas-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                        Caixas de e-mail
                        <span class="rc-count-pill">{$rc_caixas_lista|@count}</span>
                    </h4>
                    <span class="rc-section-sub">Ocupam vaga</span>
                </div>
                {if !$rc_caixas_lista}
                    <div class="rc-section-empty">Nenhuma caixa de e-mail criada ainda.</div>
                {else}
                    <ul class="rc-list">
                    {foreach $rc_caixas_lista as $c}
                        {assign var=rc_idx value="c-{$c@iteration}"}
                        {assign var=rc_situacao_cls value='unknown'}
                        {if $c.ativa}
                            {assign var=rc_situacao_cls value='active'}
                        {elseif $c.situacao == 'Suspensa'}
                            {assign var=rc_situacao_cls value='suspended'}
                        {elseif $c.situacao == 'Aguardando ativação'}
                            {assign var=rc_situacao_cls value='pending'}
                        {/if}
                        {assign var=rc_pct value=null}
                        {assign var=rc_espaco_txt value=$c.espaco}
                        {if $c.espaco}
                            {assign var=rc_pct_raw value=$c.espaco|regex_replace:'/^.*\((\d+)%\).*$/':'$1'}
                            {if $rc_pct_raw !== $c.espaco}
                                {assign var=rc_pct value=$rc_pct_raw+0}
                                {assign var=rc_espaco_txt value=$c.espaco|regex_replace:'/\s*\(\d+%\)\s*$/':''}
                            {/if}
                        {/if}
                        {assign var=rc_dest_join value="\n"|implode:$c.destinos}
                        {assign var=rc_dest_space value=" "|implode:$c.destinos}
                        <li class="rc-row{if $rc_situacao_cls == 'suspended'} rc-row-suspended{/if}"
                            data-rc-row
                            data-rc-search="{$c.email|escape} {$rc_dest_space|escape}"
                            data-rc-email="{$c.email|escape}"
                            data-rc-caixa="1"
                            data-rc-ativa="{if $c.ativa}1{else}0{/if}"
                            data-rc-reativavel="{if $c.reativavel}1{else}0{/if}"
                            data-rc-situacao="{$c.situacao|escape}"
                            data-rc-destinos="{$rc_dest_join|escape}">
                            <span class="rc-avatar{if $rc_situacao_cls == 'suspended'} rc-avatar-suspended{elseif $rc_situacao_cls == 'unknown'} rc-avatar-unknown{/if}" aria-hidden="true">{$c.email|truncate:1:'':true|escape}</span>
                            <div class="rc-row-main">
                                <div class="rc-row-title">
                                    <span class="rc-row-email">{$c.email|escape}</span>
                                    <span class="rc-badge rc-badge-{$rc_situacao_cls}"{if $rc_situacao_cls == 'unknown'} title="O servidor retornou uma situação não reconhecida para esta conta."{/if}>
                                        <span class="rc-badge-dot" aria-hidden="true"></span>{$c.situacao|escape}
                                    </span>
                                </div>
                                {if $c.destinos}
                                    <div class="rc-row-sub">
                                        <span class="rc-chip rc-chip-accent">
                                            Encaminha para {$c.destinos|@count} {if $c.destinos|@count == 1}destino{else}destinos{/if}
                                        </span>
                                    </div>
                                {/if}
                                {if $rc_situacao_cls == 'unknown'}
                                    <div class="rc-row-sub">Situação não reconhecida pela integração. Fale com o suporte se notar algo incomum.</div>
                                {/if}
                            </div>

                            <div class="rc-row-quota{if $rc_pct !== null && $rc_pct >= 90} rc-row-quota-danger{elseif $rc_pct !== null && $rc_pct >= 75} rc-row-quota-warn{/if}">
                                {if $rc_pct !== null}
                                    <div class="rc-row-quota-top">
                                        <span>{$rc_espaco_txt|escape}</span>
                                        <span class="rc-row-quota-pct">{$rc_pct}%</span>
                                    </div>
                                    <div class="rc-progress" role="progressbar" aria-valuenow="{$rc_pct}" aria-valuemin="0" aria-valuemax="100" aria-label="Espaço usado em {$c.email|escape}">
                                        <div class="rc-progress-fill{if $rc_pct >= 90} rc-meter-danger{elseif $rc_pct >= 75} rc-meter-warn{/if}" style="width: {if $rc_pct > 100}100{else}{$rc_pct}{/if}%;"></div>
                                    </div>
                                    {if $rc_pct >= 90}
                                        <span class="rc-quota-flag rc-quota-flag-danger">Quase cheia</span>
                                    {elseif $rc_pct >= 75}
                                        <span class="rc-quota-flag rc-quota-flag-warn">Perto do limite</span>
                                    {/if}
                                {elseif $c.espaco}
                                    <span class="rc-quota-na">{$c.espaco|escape}</span>
                                {else}
                                    <span class="rc-quota-na">Espaço indisponível</span>
                                {/if}
                            </div>

                            <div class="rc-row-actions">
                                {if $c.webmail}
                                    <a class="rc-btn rc-btn-secondary rc-btn-sm rc-btn-webmail" href="{$c.webmail|escape}" target="_blank" rel="noopener noreferrer">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>
                                        Webmail<span class="rc-sr-only"> de {$c.email|escape} em nova aba</span>
                                    </a>
                                {/if}
                                <div class="rc-menu-wrap rc-js-only">
                                    <button type="button" class="rc-btn rc-btn-ghost rc-btn-icon" data-rc-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Ações para {$c.email|escape}">
                                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>
                                    </button>
                                    <ul class="rc-menu" role="menu" hidden>
                                        <li role="none"><button type="button" class="rc-menu-item" role="menuitem" data-rc-action="redefinir">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
                                            Redefinir senha
                                        </button></li>
                                        <li role="none"><button type="button" class="rc-menu-item" role="menuitem" data-rc-action="trocar">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                            Trocar senha
                                        </button></li>
                                        <li role="none"><button type="button" class="rc-menu-item" role="menuitem" data-rc-action="encaminhamento">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 17 5-5-5-5"/><path d="M4 18v-2a4 4 0 0 1 4-4h12"/></svg>
                                            Encaminhamento
                                            {if $c.destinos}<span class="rc-menu-meta">{$c.destinos|@count}</span>{/if}
                                        </button></li>
                                        {if $c.ativa}
                                            <li class="rc-menu-sep" role="separator"></li>
                                            <li role="none"><button type="button" class="rc-menu-item rc-menu-item-warn" role="menuitem" data-rc-action="suspender">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/></svg>
                                                Suspender conta
                                            </button></li>
                                        {elseif $c.reativavel}
                                            <li class="rc-menu-sep" role="separator"></li>
                                            <li role="none"><button type="button" class="rc-menu-item rc-menu-item-success" role="menuitem" data-rc-action="reativar">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/></svg>
                                                Reativar conta
                                            </button></li>
                                        {/if}
                                        <li class="rc-menu-sep" role="separator"></li>
                                        <li role="none"><button type="button" class="rc-menu-item rc-menu-item-danger" role="menuitem" data-rc-action="excluir">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                            Excluir conta
                                        </button></li>
                                    </ul>
                                </div>
                            </div>

                            {* Fallback completo sem JS *}
                            <details class="rc-nojs-block rc-nojs-only">
                                <summary class="rc-btn rc-btn-secondary rc-btn-sm">Gerenciar<span class="rc-sr-only"> {$c.email|escape}</span></summary>
                                <div class="rc-nojs-grid">
                                    <div class="rc-nojs-panel">
                                        <h5>Redefinir senha</h5>
                                        <form method="post" action="clientarea.php?action=productdetails">
                                            {$campos nofilter}
                                            <input type="hidden" name="operacao" value="redefinir">
                                            <input type="hidden" name="email" value="{$c.email|escape}">
                                            <p class="rc-help" style="margin-bottom: 8px;">Gera uma senha nova, mostrada uma única vez. A atual deixa de funcionar.</p>
                                            <button type="submit" class="rc-btn rc-btn-secondary rc-btn-sm">Gerar senha nova</button>
                                        </form>
                                    </div>
                                    <div class="rc-nojs-panel">
                                        <h5>Trocar senha</h5>
                                        <form method="post" action="clientarea.php?action=productdetails">
                                            {$campos nofilter}
                                            <input type="hidden" name="operacao" value="trocar">
                                            <input type="hidden" name="email" value="{$c.email|escape}">
                                            <div class="rc-field"><label class="rc-label" for="rc-atual-{$rc_idx}">Senha atual</label><input id="rc-atual-{$rc_idx}" class="rc-input" type="password" name="senha_atual" autocomplete="off" required></div>
                                            <div class="rc-field"><label class="rc-label" for="rc-nova-{$rc_idx}">Senha nova</label><input id="rc-nova-{$rc_idx}" class="rc-input" type="password" name="senha" autocomplete="new-password" required></div>
                                            <div class="rc-field"><label class="rc-label" for="rc-repetida-{$rc_idx}">Repita a senha nova</label><input id="rc-repetida-{$rc_idx}" class="rc-input" type="password" name="senha_repetida" autocomplete="new-password" required></div>
                                            <button type="submit" class="rc-btn rc-btn-secondary rc-btn-sm">Trocar senha</button>
                                        </form>
                                    </div>
                                    <div class="rc-nojs-panel">
                                        <h5>Encaminhamento</h5>
                                        {foreach $c.destinos as $d}
                                            <form method="post" action="clientarea.php?action=productdetails" style="margin-bottom: 6px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                {$campos nofilter}
                                                <input type="hidden" name="operacao" value="remover">
                                                <input type="hidden" name="email" value="{$c.email|escape}">
                                                <input type="hidden" name="destino" value="{$d|escape}">
                                                <span class="rc-chip">{$d|escape}</span>
                                                <button type="submit" class="rc-btn rc-btn-secondary rc-btn-sm">Remover<span class="rc-sr-only"> {$d|escape}</span></button>
                                            </form>
                                        {/foreach}
                                        <form method="post" action="clientarea.php?action=productdetails" style="margin-top: 8px;">
                                            {$campos nofilter}
                                            <input type="hidden" name="operacao" value="adicionar">
                                            <input type="hidden" name="email" value="{$c.email|escape}">
                                            <div class="rc-field"><label class="rc-label" for="rc-destinos-{$rc_idx}">Novos destinos</label><input id="rc-destinos-{$rc_idx}" class="rc-input" type="text" name="destinos" inputmode="email" autocapitalize="none" autocomplete="off" required><small class="rc-help">Separe vários endereços por vírgula.</small></div>
                                            <button type="submit" class="rc-btn rc-btn-secondary rc-btn-sm">Adicionar destinos</button>
                                        </form>
                                    </div>
                                    {if $c.ativa}
                                        <div class="rc-nojs-panel">
                                            <h5>Suspender</h5>
                                            <form method="post" action="clientarea.php?action=productdetails">
                                                {$campos nofilter}
                                                <input type="hidden" name="operacao" value="suspender">
                                                <input type="hidden" name="email" value="{$c.email|escape}">
                                                <p class="rc-help" style="margin-bottom: 8px;">A conta para de funcionar até você reativá-la.</p>
                                                <button type="submit" class="rc-btn rc-btn-warn rc-btn-sm">Suspender conta</button>
                                            </form>
                                        </div>
                                    {elseif $c.reativavel}
                                        <div class="rc-nojs-panel">
                                            <h5>Reativar</h5>
                                            <form method="post" action="clientarea.php?action=productdetails">
                                                {$campos nofilter}
                                                <input type="hidden" name="operacao" value="reativar">
                                                <input type="hidden" name="email" value="{$c.email|escape}">
                                                <button type="submit" class="rc-btn rc-btn-success rc-btn-sm">Reativar conta</button>
                                            </form>
                                        </div>
                                    {/if}
                                    <div class="rc-nojs-panel">
                                        <h5>Excluir</h5>
                                        <form method="post" action="clientarea.php?action=productdetails">
                                            {$campos nofilter}
                                            <input type="hidden" name="operacao" value="excluir">
                                            <input type="hidden" name="email" value="{$c.email|escape}">
                                            <p class="rc-field-error" style="margin-bottom: 8px;">A exclusão pode apagar todas as mensagens e não pode ser desfeita por aqui.</p>
                                            <div class="rc-field"><label class="rc-label" for="rc-excluir-{$rc_idx}">Digite {$c.email|escape} para confirmar</label><input id="rc-excluir-{$rc_idx}" class="rc-input" type="text" name="confirmacao" inputmode="email" autocapitalize="none" autocomplete="off" required></div>
                                            <button type="submit" class="rc-btn rc-btn-danger rc-btn-sm">Excluir conta</button>
                                        </form>
                                    </div>
                                </div>
                            </details>
                        </li>
                    {/foreach}
                    </ul>
                {/if}
            </section>

            {* Seção 2: Encaminhamentos *}
            <section class="rc-section" aria-labelledby="rc-sec-encs-title" data-rc-section="encaminhamentos">
                <div class="rc-section-head">
                    <h4 class="rc-section-title" id="rc-sec-encs-title">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 17 5-5-5-5"/><path d="M4 18v-2a4 4 0 0 1 4-4h12"/></svg>
                        Encaminhamentos
                        <span class="rc-count-pill">{$rc_encs_lista|@count}</span>
                    </h4>
                    <span class="rc-section-sub">Não ocupam vaga</span>
                </div>
                {if !$rc_encs_lista}
                    <div class="rc-section-empty">Nenhum encaminhamento criado ainda.</div>
                {else}
                    <ul class="rc-list">
                    {foreach $rc_encs_lista as $c}
                        {assign var=rc_idx value="e-{$c@iteration}"}
                        {assign var=rc_situacao_cls value='unknown'}
                        {if $c.ativa}
                            {assign var=rc_situacao_cls value='active'}
                        {elseif $c.situacao == 'Suspensa'}
                            {assign var=rc_situacao_cls value='suspended'}
                        {elseif $c.situacao == 'Aguardando ativação'}
                            {assign var=rc_situacao_cls value='pending'}
                        {/if}
                        {assign var=rc_dest_join value="\n"|implode:$c.destinos}
                        {assign var=rc_dest_space value=" "|implode:$c.destinos}
                        <li class="rc-row{if $rc_situacao_cls == 'suspended'} rc-row-suspended{/if}"
                            data-rc-row
                            data-rc-search="{$c.email|escape} {$rc_dest_space|escape}"
                            data-rc-email="{$c.email|escape}"
                            data-rc-caixa="0"
                            data-rc-ativa="{if $c.ativa}1{else}0{/if}"
                            data-rc-reativavel="{if $c.reativavel}1{else}0{/if}"
                            data-rc-situacao="{$c.situacao|escape}"
                            data-rc-destinos="{$rc_dest_join|escape}">
                            <span class="rc-avatar rc-avatar-fwd{if $rc_situacao_cls == 'suspended'} rc-avatar-suspended{elseif $rc_situacao_cls == 'unknown'} rc-avatar-unknown{/if}" aria-hidden="true">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 17 5-5-5-5"/><path d="M4 18v-2a4 4 0 0 1 4-4h12"/></svg>
                            </span>
                            <div class="rc-row-main">
                                <div class="rc-row-title">
                                    <span class="rc-row-email">{$c.email|escape}</span>
                                    <span class="rc-badge rc-badge-{$rc_situacao_cls}">
                                        <span class="rc-badge-dot" aria-hidden="true"></span>{$c.situacao|escape}
                                    </span>
                                </div>
                                {if $c.destinos}
                                    <div class="rc-chip-list" aria-label="Destinos de {$c.email|escape}">
                                        {foreach $c.destinos as $d}
                                            {if $d@iteration <= 3}
                                                <span class="rc-chip">{$d|escape}</span>
                                            {/if}
                                        {/foreach}
                                        {if $c.destinos|@count > 3}
                                            <span class="rc-chip rc-chip-accent">+{$c.destinos|@count - 3}</span>
                                        {/if}
                                    </div>
                                {/if}
                            </div>

                            <div class="rc-row-actions">
                                <button type="button" class="rc-btn rc-btn-secondary rc-btn-sm rc-js-only" data-rc-action="encaminhamento">
                                    Destinos ({$c.destinos|@count})
                                </button>
                                <div class="rc-menu-wrap rc-js-only">
                                    <button type="button" class="rc-btn rc-btn-ghost rc-btn-icon" data-rc-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Ações para {$c.email|escape}">
                                        <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>
                                    </button>
                                    <ul class="rc-menu" role="menu" hidden>
                                        <li role="none"><button type="button" class="rc-menu-item" role="menuitem" data-rc-action="encaminhamento">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 17 5-5-5-5"/><path d="M4 18v-2a4 4 0 0 1 4-4h12"/></svg>
                                            Gerenciar destinos
                                        </button></li>
                                        {if $c.ativa}
                                            <li class="rc-menu-sep" role="separator"></li>
                                            <li role="none"><button type="button" class="rc-menu-item rc-menu-item-warn" role="menuitem" data-rc-action="suspender">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/></svg>
                                                Suspender conta
                                            </button></li>
                                        {elseif $c.reativavel}
                                            <li class="rc-menu-sep" role="separator"></li>
                                            <li role="none"><button type="button" class="rc-menu-item rc-menu-item-success" role="menuitem" data-rc-action="reativar">
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/></svg>
                                                Reativar conta
                                            </button></li>
                                        {/if}
                                        <li class="rc-menu-sep" role="separator"></li>
                                        <li role="none"><button type="button" class="rc-menu-item rc-menu-item-danger" role="menuitem" data-rc-action="excluir">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>
                                            Excluir conta
                                        </button></li>
                                    </ul>
                                </div>
                            </div>

                            {* Fallback completo sem JS *}
                            <details class="rc-nojs-block rc-nojs-only">
                                <summary class="rc-btn rc-btn-secondary rc-btn-sm">Gerenciar<span class="rc-sr-only"> {$c.email|escape}</span></summary>
                                <div class="rc-nojs-grid">
                                    <div class="rc-nojs-panel">
                                        <h5>Encaminhamento</h5>
                                        {foreach $c.destinos as $d}
                                            <form method="post" action="clientarea.php?action=productdetails" style="margin-bottom: 6px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                {$campos nofilter}
                                                <input type="hidden" name="operacao" value="remover">
                                                <input type="hidden" name="email" value="{$c.email|escape}">
                                                <input type="hidden" name="destino" value="{$d|escape}">
                                                <span class="rc-chip">{$d|escape}</span>
                                                <button type="submit" class="rc-btn rc-btn-secondary rc-btn-sm">Remover<span class="rc-sr-only"> {$d|escape}</span></button>
                                            </form>
                                        {/foreach}
                                        <form method="post" action="clientarea.php?action=productdetails" style="margin-top: 8px;">
                                            {$campos nofilter}
                                            <input type="hidden" name="operacao" value="adicionar">
                                            <input type="hidden" name="email" value="{$c.email|escape}">
                                            <div class="rc-field"><label class="rc-label" for="rc-destinos-{$rc_idx}">Novos destinos</label><input id="rc-destinos-{$rc_idx}" class="rc-input" type="text" name="destinos" inputmode="email" autocapitalize="none" autocomplete="off" required><small class="rc-help">Separe vários endereços por vírgula.</small></div>
                                            <button type="submit" class="rc-btn rc-btn-secondary rc-btn-sm">Adicionar destinos</button>
                                        </form>
                                    </div>
                                    {if $c.ativa}
                                        <div class="rc-nojs-panel">
                                            <h5>Suspender</h5>
                                            <form method="post" action="clientarea.php?action=productdetails">
                                                {$campos nofilter}
                                                <input type="hidden" name="operacao" value="suspender">
                                                <input type="hidden" name="email" value="{$c.email|escape}">
                                                <p class="rc-help" style="margin-bottom: 8px;">A conta para de funcionar até você reativá-la.</p>
                                                <button type="submit" class="rc-btn rc-btn-warn rc-btn-sm">Suspender conta</button>
                                            </form>
                                        </div>
                                    {elseif $c.reativavel}
                                        <div class="rc-nojs-panel">
                                            <h5>Reativar</h5>
                                            <form method="post" action="clientarea.php?action=productdetails">
                                                {$campos nofilter}
                                                <input type="hidden" name="operacao" value="reativar">
                                                <input type="hidden" name="email" value="{$c.email|escape}">
                                                <button type="submit" class="rc-btn rc-btn-success rc-btn-sm">Reativar conta</button>
                                            </form>
                                        </div>
                                    {/if}
                                    <div class="rc-nojs-panel">
                                        <h5>Excluir</h5>
                                        <form method="post" action="clientarea.php?action=productdetails">
                                            {$campos nofilter}
                                            <input type="hidden" name="operacao" value="excluir">
                                            <input type="hidden" name="email" value="{$c.email|escape}">
                                            <p class="rc-field-error" style="margin-bottom: 8px;">A exclusão pode apagar todas as mensagens e não pode ser desfeita por aqui.</p>
                                            <div class="rc-field"><label class="rc-label" for="rc-excluir-{$rc_idx}">Digite {$c.email|escape} para confirmar</label><input id="rc-excluir-{$rc_idx}" class="rc-input" type="text" name="confirmacao" inputmode="email" autocapitalize="none" autocomplete="off" required></div>
                                            <button type="submit" class="rc-btn rc-btn-danger rc-btn-sm">Excluir conta</button>
                                        </form>
                                    </div>
                                </div>
                            </details>
                        </li>
                    {/foreach}
                    </ul>
                {/if}
            </section>
        {/if}

        {* Modais compartilhados (JS) — um único conjunto mesmo com 200 contas *}
        {if $rc_tem_vaga}
        <div class="rc-modal-backdrop" id="rc-modal-criar" role="dialog" aria-modal="true" aria-labelledby="rc-modal-criar-title" hidden>
            <div class="rc-modal-dialog rc-modal-dialog-wide">
                <div class="rc-modal-header">
                    <div class="rc-modal-title-wrap">
                        <span class="rc-modal-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
                        </span>
                        <h4 class="rc-modal-title" id="rc-modal-criar-title">Criar caixa de e-mail</h4>
                    </div>
                    <button type="button" class="rc-modal-close" data-rc-close-modal aria-label="Fechar modal">&times;</button>
                </div>
                <form method="post" action="clientarea.php?action=productdetails" data-rc-form="criar">
                    <div class="rc-modal-body">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="criar">
                        <div class="rc-field">
                            <label class="rc-label" for="rc-m-criar-conta">Nome da conta</label>
                            <div class="rc-input-group">
                                <input id="rc-m-criar-conta" class="rc-input" type="text" name="nome_conta" placeholder="ex.: contato" autocapitalize="none" autocomplete="off" required>
                                <span class="rc-input-suffix">@{$email.dominio|escape}</span>
                            </div>
                        </div>
                        <div class="rc-field-row">
                            <div class="rc-field">
                                <label class="rc-label" for="rc-m-criar-nome">Nome de quem usa</label>
                                <input id="rc-m-criar-nome" class="rc-input" type="text" name="nome" autocomplete="off" required>
                            </div>
                            <div class="rc-field">
                                <label class="rc-label" for="rc-m-criar-sobrenome">Sobrenome</label>
                                <input id="rc-m-criar-sobrenome" class="rc-input" type="text" name="sobrenome" autocomplete="off" required>
                            </div>
                        </div>
                        <div class="rc-field">
                            <label class="rc-label" for="rc-m-criar-aviso">E-mail para avisos</label>
                            <input id="rc-m-criar-aviso" class="rc-input" type="email" name="email_aviso" value="{$email.aviso_para|escape}" required>
                            <small class="rc-help">Um endereço que já funcione, diferente da conta nova.</small>
                        </div>
                        <div class="rc-field-row">
                            <div class="rc-field">
                                <label class="rc-label" for="rc-m-criar-senha">Senha</label>
                                <div class="rc-pwd-wrap">
                                    <input id="rc-m-criar-senha" class="rc-input" type="password" name="senha" autocomplete="new-password" required>
                                    <button type="button" class="rc-pwd-toggle" data-rc-toggle-pwd="rc-m-criar-senha" aria-label="Mostrar senha">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div class="rc-field">
                                <label class="rc-label" for="rc-m-criar-repetida">Repita a senha</label>
                                <div class="rc-pwd-wrap">
                                    <input id="rc-m-criar-repetida" class="rc-input" type="password" name="senha_repetida" autocomplete="new-password" required>
                                    <button type="button" class="rc-pwd-toggle" data-rc-toggle-pwd="rc-m-criar-repetida" aria-label="Mostrar confirmação de senha">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <span class="rc-field-error" id="rc-m-criar-erro" hidden></span>
                    </div>
                    <div class="rc-modal-footer">
                        <button type="button" class="rc-btn rc-btn-secondary" data-rc-close-modal>Cancelar</button>
                        <button type="submit" class="rc-btn rc-btn-primary" data-rc-submit>Criar caixa</button>
                    </div>
                </form>
            </div>
        </div>
        {/if}

        <div class="rc-modal-backdrop" id="rc-modal-encaminhar" role="dialog" aria-modal="true" aria-labelledby="rc-modal-enc-title" hidden>
            <div class="rc-modal-dialog">
                <div class="rc-modal-header">
                    <div class="rc-modal-title-wrap">
                        <span class="rc-modal-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 17 5-5-5-5"/><path d="M4 18v-2a4 4 0 0 1 4-4h12"/></svg>
                        </span>
                        <h4 class="rc-modal-title" id="rc-modal-enc-title">Criar encaminhamento</h4>
                    </div>
                    <button type="button" class="rc-modal-close" data-rc-close-modal aria-label="Fechar modal">&times;</button>
                </div>
                <form method="post" action="clientarea.php?action=productdetails" data-rc-form="encaminhar">
                    <div class="rc-modal-body">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="encaminhar">
                        <p class="rc-help" style="margin: 0 0 14px; font-size: 13px;">Um endereço sem caixa própria: as mensagens recebidas vão direto para os destinos abaixo. Não ocupa vaga.</p>
                        <div class="rc-field">
                            <label class="rc-label" for="rc-m-enc-conta">Nome da conta</label>
                            <div class="rc-input-group">
                                <input id="rc-m-enc-conta" class="rc-input" type="text" name="nome_conta" placeholder="ex.: financeiro" autocapitalize="none" autocomplete="off" required>
                                <span class="rc-input-suffix">@{$email.dominio|escape}</span>
                            </div>
                        </div>
                        <div class="rc-field">
                            <label class="rc-label" for="rc-m-enc-destinos">Destinos</label>
                            <input id="rc-m-enc-destinos" class="rc-input" type="text" name="destinos" placeholder="ex.: ana@empresa.com.br, joao@empresa.com.br" inputmode="email" autocapitalize="none" autocomplete="off" required>
                            <small class="rc-help">Separe vários endereços por vírgula.</small>
                        </div>
                    </div>
                    <div class="rc-modal-footer">
                        <button type="button" class="rc-btn rc-btn-secondary" data-rc-close-modal>Cancelar</button>
                        <button type="submit" class="rc-btn rc-btn-primary" data-rc-submit>Criar encaminhamento</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="rc-modal-backdrop" id="rc-modal-redefinir" role="dialog" aria-modal="true" aria-labelledby="rc-modal-redef-title" hidden>
            <div class="rc-modal-dialog">
                <div class="rc-modal-header rc-modal-header-warn">
                    <div class="rc-modal-title-wrap">
                        <span class="rc-modal-icon rc-modal-icon-warn" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
                        </span>
                        <h4 class="rc-modal-title" id="rc-modal-redef-title">Redefinir senha</h4>
                    </div>
                    <button type="button" class="rc-modal-close" data-rc-close-modal aria-label="Fechar modal">&times;</button>
                </div>
                <form method="post" action="clientarea.php?action=productdetails" data-rc-form="redefinir">
                    <div class="rc-modal-body">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="redefinir">
                        <input type="hidden" name="email" value="" data-rc-field="email">
                        <div class="rc-account-pill" data-rc-label="email"></div>
                        <p style="margin: 0 0 10px;">O servidor gera uma senha nova e ela será mostrada <strong>uma única vez</strong> na próxima tela.</p>
                        <div class="rc-alert rc-alert-warning" style="margin-bottom: 0;">
                            <span class="rc-alert-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                            </span>
                            <div class="rc-alert-body">A senha atual deixa de funcionar imediatamente. Programas e celulares precisarão ser atualizados.</div>
                        </div>
                    </div>
                    <div class="rc-modal-footer">
                        <button type="button" class="rc-btn rc-btn-secondary" data-rc-close-modal>Cancelar</button>
                        <button type="submit" class="rc-btn rc-btn-primary" data-rc-submit>Gerar senha nova</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="rc-modal-backdrop" id="rc-modal-trocar" role="dialog" aria-modal="true" aria-labelledby="rc-modal-trocar-title" hidden>
            <div class="rc-modal-dialog">
                <div class="rc-modal-header">
                    <div class="rc-modal-title-wrap">
                        <span class="rc-modal-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        </span>
                        <h4 class="rc-modal-title" id="rc-modal-trocar-title">Trocar senha</h4>
                    </div>
                    <button type="button" class="rc-modal-close" data-rc-close-modal aria-label="Fechar modal">&times;</button>
                </div>
                <form method="post" action="clientarea.php?action=productdetails" data-rc-form="trocar">
                    <div class="rc-modal-body">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="trocar">
                        <input type="hidden" name="email" value="" data-rc-field="email">
                        <div class="rc-account-pill" data-rc-label="email"></div>
                        <div class="rc-field">
                            <label class="rc-label" for="rc-m-atual">Senha atual</label>
                            <div class="rc-pwd-wrap">
                                <input id="rc-m-atual" class="rc-input" type="password" name="senha_atual" autocomplete="off" required>
                                <button type="button" class="rc-pwd-toggle" data-rc-toggle-pwd="rc-m-atual" aria-label="Mostrar senha atual">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="rc-field">
                            <label class="rc-label" for="rc-m-nova">Senha nova</label>
                            <div class="rc-pwd-wrap">
                                <input id="rc-m-nova" class="rc-input" type="password" name="senha" autocomplete="new-password" required>
                                <button type="button" class="rc-pwd-toggle" data-rc-toggle-pwd="rc-m-nova" aria-label="Mostrar senha nova">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="rc-field">
                            <label class="rc-label" for="rc-m-repetida">Repita a senha nova</label>
                            <div class="rc-pwd-wrap">
                                <input id="rc-m-repetida" class="rc-input" type="password" name="senha_repetida" autocomplete="new-password" required>
                                <button type="button" class="rc-pwd-toggle" data-rc-toggle-pwd="rc-m-repetida" aria-label="Mostrar confirmação de senha">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </div>
                        </div>
                        <span class="rc-field-error" id="rc-m-trocar-erro" hidden></span>
                    </div>
                    <div class="rc-modal-footer">
                        <button type="button" class="rc-btn rc-btn-secondary" data-rc-close-modal>Cancelar</button>
                        <button type="submit" class="rc-btn rc-btn-primary" data-rc-submit>Salvar senha nova</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="rc-modal-backdrop" id="rc-modal-encaminhamento" role="dialog" aria-modal="true" aria-labelledby="rc-modal-enc-edit-title" hidden>
            <div class="rc-modal-dialog">
                <div class="rc-modal-header">
                    <div class="rc-modal-title-wrap">
                        <span class="rc-modal-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 17 5-5-5-5"/><path d="M4 18v-2a4 4 0 0 1 4-4h12"/></svg>
                        </span>
                        <h4 class="rc-modal-title" id="rc-modal-enc-edit-title">Gerenciar encaminhamento</h4>
                    </div>
                    <button type="button" class="rc-modal-close" data-rc-close-modal aria-label="Fechar modal">&times;</button>
                </div>
                <div class="rc-modal-body">
                    <div class="rc-account-pill" data-rc-label="email"></div>
                    <p class="rc-divider-text">Destinos atuais</p>
                    <div class="rc-tag-area" id="rc-m-destinos-lista"></div>
                    <p class="rc-help" id="rc-m-destinos-aviso" style="margin: -6px 0 14px;" hidden></p>

                    <div id="rc-campos-base" hidden>
                        {$campos nofilter}
                    </div>

                    <form method="post" action="clientarea.php?action=productdetails" data-rc-form="adicionar">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="adicionar">
                        <input type="hidden" name="email" value="" data-rc-field="email">
                        <div class="rc-field">
                            <label class="rc-label" for="rc-m-add-destinos">Adicionar novos destinos</label>
                            <input id="rc-m-add-destinos" class="rc-input" type="text" name="destinos" placeholder="ex.: copia@empresa.com.br" inputmode="email" autocapitalize="none" autocomplete="off" required>
                            <small class="rc-help">Separe vários endereços por vírgula.</small>
                        </div>
                        <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px;">
                            <button type="button" class="rc-btn rc-btn-secondary" data-rc-close-modal>Fechar</button>
                            <button type="submit" class="rc-btn rc-btn-primary" data-rc-submit>Adicionar destinos</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="rc-modal-backdrop" id="rc-modal-suspender" role="dialog" aria-modal="true" aria-labelledby="rc-modal-susp-title" hidden>
            <div class="rc-modal-dialog">
                <div class="rc-modal-header rc-modal-header-warn">
                    <div class="rc-modal-title-wrap">
                        <span class="rc-modal-icon rc-modal-icon-warn" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="10" y1="15" x2="10" y2="9"/><line x1="14" y1="15" x2="14" y2="9"/></svg>
                        </span>
                        <h4 class="rc-modal-title" id="rc-modal-susp-title">Suspender conta</h4>
                    </div>
                    <button type="button" class="rc-modal-close" data-rc-close-modal aria-label="Fechar modal">&times;</button>
                </div>
                <form method="post" action="clientarea.php?action=productdetails" data-rc-form="suspender">
                    <div class="rc-modal-body">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="suspender">
                        <input type="hidden" name="email" value="" data-rc-field="email">
                        <div class="rc-account-pill" data-rc-label="email"></div>
                        <p style="margin: 0;">A conta para de funcionar até você reativá-la. Os dados e a vaga continuam preservados.</p>
                    </div>
                    <div class="rc-modal-footer">
                        <button type="button" class="rc-btn rc-btn-secondary" data-rc-close-modal>Cancelar</button>
                        <button type="submit" class="rc-btn rc-btn-warn" data-rc-submit>Suspender conta</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="rc-modal-backdrop" id="rc-modal-reativar" role="dialog" aria-modal="true" aria-labelledby="rc-modal-reat-title" hidden>
            <div class="rc-modal-dialog">
                <div class="rc-modal-header">
                    <div class="rc-modal-title-wrap">
                        <span class="rc-modal-icon rc-modal-icon-success" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/></svg>
                        </span>
                        <h4 class="rc-modal-title" id="rc-modal-reat-title">Reativar conta</h4>
                    </div>
                    <button type="button" class="rc-modal-close" data-rc-close-modal aria-label="Fechar modal">&times;</button>
                </div>
                <form method="post" action="clientarea.php?action=productdetails" data-rc-form="reativar">
                    <div class="rc-modal-body">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="reativar">
                        <input type="hidden" name="email" value="" data-rc-field="email">
                        <div class="rc-account-pill" data-rc-label="email"></div>
                        <p style="margin: 0;">A conta volta a funcionar normalmente após a confirmação do servidor.</p>
                    </div>
                    <div class="rc-modal-footer">
                        <button type="button" class="rc-btn rc-btn-secondary" data-rc-close-modal>Cancelar</button>
                        <button type="submit" class="rc-btn rc-btn-success" data-rc-submit>Reativar conta</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="rc-modal-backdrop" id="rc-modal-excluir" role="dialog" aria-modal="true" aria-labelledby="rc-modal-excl-title" hidden>
            <div class="rc-modal-dialog">
                <div class="rc-modal-header rc-modal-header-danger">
                    <div class="rc-modal-title-wrap">
                        <span class="rc-modal-icon rc-modal-icon-danger" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
                        </span>
                        <h4 class="rc-modal-title" id="rc-modal-excl-title">Excluir conta</h4>
                    </div>
                    <button type="button" class="rc-modal-close" data-rc-close-modal aria-label="Fechar modal">&times;</button>
                </div>
                <form method="post" action="clientarea.php?action=productdetails" data-rc-form="excluir">
                    <div class="rc-modal-body">
                        {$campos nofilter}
                        <input type="hidden" name="operacao" value="excluir">
                        <input type="hidden" name="email" value="" data-rc-field="email">
                        <div class="rc-account-pill rc-account-pill-danger" data-rc-label="email"></div>
                        <div class="rc-alert rc-alert-danger" style="margin-bottom: 14px;">
                            <span class="rc-alert-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
                            </span>
                            <div class="rc-alert-body"><strong>Ação irreversível.</strong> A exclusão pode apagar todas as mensagens e não pode ser desfeita por aqui.</div>
                        </div>
                        <div class="rc-field">
                            <label class="rc-label" for="rc-m-excluir-conf">Digite <strong id="rc-m-excluir-alvo"></strong> para confirmar</label>
                            <input id="rc-m-excluir-conf" class="rc-input rc-input-danger" type="text" name="confirmacao" inputmode="email" autocapitalize="none" autocomplete="off" required>
                        </div>
                    </div>
                    <div class="rc-modal-footer">
                        <button type="button" class="rc-btn rc-btn-secondary" data-rc-close-modal>Cancelar</button>
                        <button type="submit" class="rc-btn rc-btn-danger" id="rc-m-excluir-btn" data-rc-submit disabled>Excluir conta</button>
                    </div>
                </form>
            </div>
        </div>
    {/if}
{/if}

{if $registros}
    <details class="rc-dns-card">
        <summary class="rc-dns-summary">
            <span class="rc-dns-summary-left">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/></svg>
                Registros DNS
                <span class="rc-count-pill">{$registros|@count}</span>
            </span>
            <svg class="rc-dns-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <div class="rc-dns-body">
            <p class="rc-dns-intro">Cadastre estes registros onde o DNS do domínio é gerenciado.</p>
            <div class="rc-dns-table-wrap">
                <table class="rc-dns-table">
                    <thead>
                        <tr>
                            <th scope="col">Tipo</th>
                            <th scope="col">Nome</th>
                            <th scope="col">Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                    {foreach $registros as $r}
                        <tr>
                            <td><span class="rc-dns-type">{$r.type|escape}</span></td>
                            <td class="rc-mono">{$r.host|escape}</td>
                            <td>
                                <div class="rc-dns-val-cell">
                                    <span class="rc-mono" data-rc-dns-val>{$r.value|escape}</span>
                                    <button type="button" class="rc-btn rc-btn-secondary rc-btn-sm rc-js-only" data-rc-copy-dns aria-label="Copiar valor do registro {$r.type|escape}">Copiar</button>
                                </div>
                            </td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
            </div>
        </div>
    </details>
{/if}

<div class="rc-sr-only" id="rc-live" aria-live="polite"></div>
</div>

{literal}<script>
(function () {
    "use strict";
    var root = document.getElementById("rc-app");
    if (!root) { return; }
    root.classList.add("rc-js");

    var liveEl = document.getElementById("rc-live");
    var announce = function (msg) {
        if (!liveEl) { return; }
        liveEl.textContent = "";
        window.setTimeout(function () { liveEl.textContent = msg; }, 20);
    };

    var copyText = function (text, btn, doneLabel) {
        var orig = btn.getAttribute("data-rc-orig-label") || btn.textContent;
        btn.setAttribute("data-rc-orig-label", orig);
        var finish = function (ok) {
            if (!ok) { announce("Não foi possível copiar automaticamente."); return; }
            btn.textContent = doneLabel || "Copiado!";
            announce("Valor copiado.");
            window.setTimeout(function () { btn.textContent = orig; }, 1800);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () { finish(true); }, function () { fallbackCopy(text, finish); });
        } else {
            fallbackCopy(text, finish);
        }
    };

    var fallbackCopy = function (text, cb) {
        var ta = document.createElement("textarea");
        ta.value = text;
        ta.setAttribute("readonly", "");
        ta.style.position = "fixed";
        ta.style.left = "-9999px";
        document.body.appendChild(ta);
        ta.select();
        var ok = false;
        try { ok = document.execCommand("copy"); } catch (e) { ok = false; }
        document.body.removeChild(ta);
        cb(ok);
    };

    /* Fechar avisos */
    root.addEventListener("click", function (ev) {
        var dismiss = ev.target.closest("[data-rc-dismiss-alert]");
        if (dismiss) {
            var al = dismiss.closest(".rc-alert");
            if (al && al.parentNode) { al.parentNode.removeChild(al); }
            return;
        }
        var copyBtn = ev.target.closest("[data-rc-copy-dns]");
        if (copyBtn) {
            var cell = copyBtn.closest(".rc-dns-val-cell");
            var valEl = cell ? cell.querySelector("[data-rc-dns-val]") : null;
            if (valEl) { copyText(valEl.textContent, copyBtn, "Copiado!"); }
            return;
        }
        var pwdBtn = ev.target.closest("[data-rc-toggle-pwd]");
        if (pwdBtn) {
            var id = pwdBtn.getAttribute("data-rc-toggle-pwd");
            var input = id ? document.getElementById(id) : null;
            if (input) {
                if (!pwdBtn.getAttribute("data-rc-orig-label")) {
                    pwdBtn.setAttribute("data-rc-orig-label", pwdBtn.getAttribute("aria-label") || "Mostrar senha");
                }
                var show = input.type === "password";
                input.type = show ? "text" : "password";
                pwdBtn.setAttribute("aria-label", show ? "Ocultar senha" : pwdBtn.getAttribute("data-rc-orig-label"));
            }
            return;
        }
    });

    /* Menus dropdown */
    var openMenu = null;
    var closeMenus = function () {
        if (!openMenu) { return; }
        openMenu.menu.hidden = true;
        openMenu.btn.setAttribute("aria-expanded", "false");
        openMenu = null;
    };

    root.addEventListener("click", function (ev) {
        var toggle = ev.target.closest("[data-rc-menu-toggle]");
        if (toggle) {
            ev.stopPropagation();
            var wrap = toggle.closest(".rc-menu-wrap");
            var menu = wrap ? wrap.querySelector(".rc-menu") : null;
            if (!menu) { return; }
            var willOpen = menu.hidden;
            closeMenus();
            if (willOpen) {
                menu.hidden = false;
                toggle.setAttribute("aria-expanded", "true");
                openMenu = { btn: toggle, menu: menu };
                var firstItem = menu.querySelector('[role="menuitem"]');
                if (firstItem) { firstItem.focus(); }
            }
            return;
        }
        if (openMenu && !openMenu.menu.contains(ev.target)) {
            closeMenus();
        }
    });

    root.addEventListener("keydown", function (ev) {
        if (openMenu) {
            var items = Array.prototype.slice.call(openMenu.menu.querySelectorAll('[role="menuitem"]'));
            var idx = items.indexOf(document.activeElement);
            if (ev.key === "Escape") {
                var btn = openMenu.btn;
                closeMenus();
                btn.focus();
                ev.preventDefault();
                return;
            }
            if (ev.key === "ArrowDown" && items.length) {
                ev.preventDefault();
                items[(idx + 1) % items.length].focus();
                return;
            }
            if (ev.key === "ArrowUp" && items.length) {
                ev.preventDefault();
                items[(idx - 1 + items.length) % items.length].focus();
                return;
            }
        }
    });

    document.addEventListener("click", function (ev) {
        if (openMenu && !root.contains(ev.target)) {
            closeMenus();
        }
    });

    /* Modais acessíveis com foco travado */
    var activeModal = null;
    var lastTrigger = null;

    var getFocusable = function (el) {
        return Array.prototype.slice.call(
            el.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')
        ).filter(function (node) {
            return node.offsetParent !== null;
        });
    };

    var setSubmitting = function (form, submitting) {
        form.setAttribute("data-rc-submitting", submitting ? "1" : "0");
        var btns = form.querySelectorAll("[data-rc-submit], button[type='submit']");
        Array.prototype.forEach.call(btns, function (b) {
            if (submitting) {
                b.disabled = true;
                if (!b.getAttribute("data-rc-orig-text")) {
                    b.setAttribute("data-rc-orig-text", b.textContent.trim());
                }
                if (b.classList.contains("rc-tag-remove")) {
                    b.textContent = "…";
                } else {
                    while (b.firstChild) { b.removeChild(b.firstChild); }
                    var sp = document.createElement("span");
                    sp.className = "rc-spinner";
                    sp.setAttribute("aria-hidden", "true");
                    b.appendChild(sp);
                    b.appendChild(document.createTextNode(" Enviando..."));
                }
            } else {
                b.disabled = false;
                var orig = b.getAttribute("data-rc-orig-text");
                if (orig) { b.textContent = orig; }
            }
        });
    };

    var resetPasswordFields = function (scope) {
        if (!scope) { return; }
        Array.prototype.forEach.call(scope.querySelectorAll("[data-rc-toggle-pwd]"), function (b) {
            var orig = b.getAttribute("data-rc-orig-label");
            if (orig) { b.setAttribute("aria-label", orig); }
            var tid = b.getAttribute("data-rc-toggle-pwd");
            var inp = tid ? document.getElementById(tid) : null;
            if (inp && scope.contains(inp)) {
                inp.value = "";
                inp.type = "password";
            }
        });
        Array.prototype.forEach.call(scope.querySelectorAll('input[type="password"], input[name="senha_atual"], input[name="senha"], input[name="senha_repetida"]'), function (i) {
            i.value = "";
            i.type = "password";
        });
        Array.prototype.forEach.call(scope.querySelectorAll("span.rc-field-error"), function (err) {
            err.hidden = true;
            err.textContent = "";
        });
    };

    var closeModal = function () {
        if (!activeModal) { return; }
        var modal = activeModal;
        resetPasswordFields(modal);
        modal.hidden = true;
        document.body.classList.remove("rc-modal-open");
        var trig = lastTrigger;
        activeModal = null;
        lastTrigger = null;
        if (trig && typeof trig.focus === "function") {
            trig.focus();
        }
    };

    window.addEventListener("pageshow", function (ev) {
        if (ev.persisted && activeModal) {
            closeModal();
        }
        resetPasswordFields(root);
    });

    var openModalById = function (modalId, trigger) {
        closeMenus();
        if (activeModal) { closeModal(); }
        var modal = document.getElementById(modalId);
        if (!modal) { return; }
        lastTrigger = trigger || document.activeElement;
        activeModal = modal;
        modal.hidden = false;
        document.body.classList.add("rc-modal-open");
        var focusable = getFocusable(modal);
        var firstInput = modal.querySelector('input:not([type="hidden"]):not([disabled])');
        if (firstInput) {
            firstInput.focus();
        } else if (focusable.length) {
            focusable[0].focus();
        }
    };

    var cloneBaseFields = function (targetForm) {
        var base = document.getElementById("rc-campos-base");
        if (!base) { return; }
        var inputs = base.querySelectorAll('input[type="hidden"]');
        Array.prototype.forEach.call(inputs, function (inp) {
            var copy = document.createElement("input");
            copy.type = "hidden";
            copy.name = inp.name;
            copy.value = inp.value;
            targetForm.appendChild(copy);
        });
    };

    var populateAccountModal = function (modal, row) {
        var email = row.getAttribute("data-rc-email") || "";
        Array.prototype.forEach.call(modal.querySelectorAll('[data-rc-field="email"]'), function (el) {
            el.value = email;
        });
        Array.prototype.forEach.call(modal.querySelectorAll('[data-rc-label="email"]'), function (el) {
            el.textContent = email;
        });
    };

    var buildForwardTags = function (row) {
        var container = document.getElementById("rc-m-destinos-lista");
        var hint = document.getElementById("rc-m-destinos-aviso");
        if (!container) { return; }
        while (container.firstChild) { container.removeChild(container.firstChild); }

        var email = row.getAttribute("data-rc-email") || "";
        var isMailbox = row.getAttribute("data-rc-caixa") === "1";
        var raw = row.getAttribute("data-rc-destinos") || "";
        var list = raw ? raw.split("\n").filter(function (s) { return s.length > 0; }) : [];

        if (!list.length) {
            var empty = document.createElement("span");
            empty.className = "rc-help";
            empty.style.margin = "0";
            empty.textContent = "Nenhum destino configurado.";
            container.appendChild(empty);
            if (hint) { hint.hidden = true; }
            return;
        }

        var lockedOnlyOne = !isMailbox && list.length === 1;
        if (hint) {
            if (lockedOnlyOne) {
                hint.hidden = false;
                hint.textContent = "Este é o único destino do encaminhamento. Adicione outro antes de remover este ou exclua a conta.";
            } else {
                hint.hidden = true;
            }
        }

        list.forEach(function (dest) {
            if (lockedOnlyOne) {
                var chipLocked = document.createElement("span");
                chipLocked.className = "rc-tag rc-tag-locked";
                chipLocked.textContent = dest;
                container.appendChild(chipLocked);
                return;
            }
            var form = document.createElement("form");
            form.method = "post";
            form.action = "clientarea.php?action=productdetails";
            form.className = "rc-tag-form";
            form.setAttribute("data-rc-form", "remover");
            cloneBaseFields(form);

            var opIn = document.createElement("input");
            opIn.type = "hidden"; opIn.name = "operacao"; opIn.value = "remover";
            var emIn = document.createElement("input");
            emIn.type = "hidden"; emIn.name = "email"; emIn.value = email;
            var dIn = document.createElement("input");
            dIn.type = "hidden"; dIn.name = "destino"; dIn.value = dest;
            form.appendChild(opIn);
            form.appendChild(emIn);
            form.appendChild(dIn);

            var tag = document.createElement("span");
            tag.className = "rc-tag";
            var label = document.createElement("span");
            label.textContent = dest;
            var btn = document.createElement("button");
            btn.type = "submit";
            btn.className = "rc-tag-remove";
            btn.setAttribute("aria-label", "Remover " + dest);
            btn.setAttribute("title", "Remover " + dest);
            btn.textContent = "×";
            tag.appendChild(label);
            tag.appendChild(btn);
            form.appendChild(tag);
            container.appendChild(form);
        });
    };

    var deleteConfirmInput = document.getElementById("rc-m-excluir-conf");
    var deleteConfirmBtn = document.getElementById("rc-m-excluir-btn");
    var deleteConfirmTarget = document.getElementById("rc-m-excluir-alvo");
    var currentDeleteEmail = "";

    var syncDeleteButton = function () {
        if (!deleteConfirmInput || !deleteConfirmBtn) { return; }
        var typed = deleteConfirmInput.value.trim().toLowerCase();
        deleteConfirmBtn.disabled = !currentDeleteEmail || typed !== currentDeleteEmail;
    };
    if (deleteConfirmInput) {
        deleteConfirmInput.addEventListener("input", syncDeleteButton);
    }

    root.addEventListener("click", function (ev) {
        var openBtn = ev.target.closest("[data-rc-open-modal]");
        if (openBtn) {
            var which = openBtn.getAttribute("data-rc-open-modal");
            openModalById("rc-modal-" + which, openBtn);
            return;
        }

        var actionBtn = ev.target.closest("[data-rc-action]");
        if (actionBtn) {
            var row = actionBtn.closest("[data-rc-row]");
            var action = actionBtn.getAttribute("data-rc-action");
            if (!row) { return; }
            var triggerBtn = actionBtn.closest(".rc-menu-wrap") ? actionBtn.closest(".rc-menu-wrap").querySelector("[data-rc-menu-toggle]") : actionBtn;
            var modal = document.getElementById("rc-modal-" + action);
            if (!modal) { return; }
            populateAccountModal(modal, row);
            if (action === "encaminhamento") {
                buildForwardTags(row);
                var addIn = document.getElementById("rc-m-add-destinos");
                if (addIn) { addIn.value = ""; }
            }
            if (action === "excluir") {
                currentDeleteEmail = (row.getAttribute("data-rc-email") || "").trim().toLowerCase();
                if (deleteConfirmTarget) { deleteConfirmTarget.textContent = row.getAttribute("data-rc-email") || ""; }
                if (deleteConfirmInput) { deleteConfirmInput.value = ""; }
                syncDeleteButton();
            }
            openModalById("rc-modal-" + action, triggerBtn);
            return;
        }

        var closeBtn = ev.target.closest("[data-rc-close-modal]");
        if (closeBtn) {
            closeModal();
            return;
        }

        if (activeModal && ev.target === activeModal) {
            closeModal();
        }
    });

    document.addEventListener("keydown", function (ev) {
        if (!activeModal) { return; }
        if (ev.key === "Escape") {
            ev.preventDefault();
            closeModal();
            return;
        }
        if (ev.key === "Tab") {
            var focusable = getFocusable(activeModal);
            if (!focusable.length) { return; }
            var first = focusable[0];
            var last = focusable[focusable.length - 1];
            if (ev.shiftKey && document.activeElement === first) {
                ev.preventDefault();
                last.focus();
            } else if (!ev.shiftKey && document.activeElement === last) {
                ev.preventDefault();
                first.focus();
            }
        }
    });

    /* Validação leve e proteção contra duplo envio */
    root.addEventListener("submit", function (ev) {
        var form = ev.target;
        if (form.getAttribute("data-rc-submitting") === "1") {
            ev.preventDefault();
            return;
        }
        var kind = form.getAttribute("data-rc-form");
        if (kind === "criar" || kind === "trocar") {
            var p1 = form.querySelector('input[name="senha"]');
            var p2 = form.querySelector('input[name="senha_repetida"]');
            var err = document.getElementById(kind === "criar" ? "rc-m-criar-erro" : "rc-m-trocar-erro");
            if (p1 && p2 && p1.value !== p2.value) {
                ev.preventDefault();
                if (err) {
                    err.textContent = "As duas senhas digitadas são diferentes.";
                    err.hidden = false;
                }
                p2.focus();
                return;
            }
            if (err) { err.hidden = true; err.textContent = ""; }
        }
        if (kind === "excluir" && currentDeleteEmail && deleteConfirmInput) {
            if (deleteConfirmInput.value.trim().toLowerCase() !== currentDeleteEmail) {
                ev.preventDefault();
                deleteConfirmInput.focus();
                return;
            }
        }
        setSubmitting(form, true);
    });

    /* Filtro rápido client-side (para listas com 5+ contas) */
    var filterInput = document.getElementById("rc-filtro");
    var filterInfo = document.getElementById("rc-filtro-info");
    var filterEmpty = document.getElementById("rc-filtro-vazio");
    var filterClear = document.getElementById("rc-filtro-limpar");
    var rows = Array.prototype.slice.call(root.querySelectorAll("[data-rc-row]"));
    var sections = Array.prototype.slice.call(root.querySelectorAll("[data-rc-section]"));

    var applyFilter = function () {
        if (!filterInput) { return; }
        var q = filterInput.value.trim().toLowerCase();
        var visibleTotal = 0;
        rows.forEach(function (r) {
            var hay = (r.getAttribute("data-rc-search") || "").toLowerCase();
            var match = !q || hay.indexOf(q) !== -1;
            r.hidden = !match;
            if (match) { visibleTotal++; }
        });
        sections.forEach(function (sec) {
            var secRows = sec.querySelectorAll("[data-rc-row]");
            if (!secRows.length) {
                sec.hidden = Boolean(q);
                return;
            }
            var secVisible = Array.prototype.some.call(secRows, function (r) { return !r.hidden; });
            sec.hidden = Boolean(q) && !secVisible;
        });
        if (filterEmpty) { filterEmpty.hidden = !(q && visibleTotal === 0); }
        if (filterInfo) {
            filterInfo.textContent = q ? (visibleTotal + (visibleTotal === 1 ? " conta encontrada" : " contas encontradas")) : "";
        }
    };
    if (filterInput) {
        filterInput.addEventListener("input", applyFilter);
    }
    if (filterClear && filterInput) {
        filterClear.addEventListener("click", function () {
            filterInput.value = "";
            applyFilter();
            filterInput.focus();
        });
    }
})();
</script>{/literal}
