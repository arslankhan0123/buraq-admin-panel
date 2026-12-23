<style>
    .ans-hero { display: flex; align-items: center; gap: 18px; flex-wrap: wrap; padding: 22px 24px; margin-bottom: 18px; position: relative; overflow: hidden; }
    .ans-hero::before { content: ""; position: absolute; inset: 0; background: linear-gradient(120deg, rgba(20, 148, 136, .16), rgba(20, 148, 136, .08) 55%, transparent); pointer-events: none; }
    .ans-hero > * { position: relative; }
    .ans-avatar { width: 52px; height: 52px; border-radius: 16px; display: grid; place-items: center; flex: none; font-weight: 800; font-size: 18px; color: #fff; background: linear-gradient(135deg, var(--primary-2), var(--accent)); box-shadow: 0 10px 24px -10px rgba(20, 148, 136, .7); }
    .ans-hero h1 { margin: 0; font-size: 22px; }
    .ans-meta { display: flex; flex-wrap: wrap; gap: 6px 16px; margin-top: 6px; color: var(--text-muted); font-size: 13.5px; }
    .ans-hero .ans-actions { margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap; }

    .ans-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 18px; align-items: start; }
    .ans-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; padding: 20px; }
    .ans-field { border: 1px solid var(--border); border-radius: 14px; padding: 14px 16px; background: var(--surface-2); min-width: 0; }
    .ans-field.wide { grid-column: 1 / -1; }
    .ans-label { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; font-size: 11.5px; letter-spacing: .08em; text-transform: uppercase; color: var(--text-muted); font-weight: 600; }
    .ans-label .req { color: var(--pink); }
    .ans-value { font-size: 15px; line-height: 1.55; word-break: break-word; }
    .ans-value.text-box { white-space: pre-wrap; font-size: 14.5px; }
    .ans-empty { color: var(--text-muted); font-style: italic; font-size: 14px; opacity: .8; }
    .ans-pill { display: inline-flex; align-items: center; padding: 4px 12px; border-radius: 999px; font-size: 13.5px; font-weight: 600; color: var(--accent); background: rgba(20, 148, 136, .12); border: 1px solid rgba(20, 148, 136, .28); }
    [data-theme="light"] .ans-pill { color: var(--primary-2); }
    .ans-pills { display: flex; flex-wrap: wrap; gap: 6px; }
    .ans-num { font: 600 18px 'JetBrains Mono', ui-monospace, monospace; }

    .ans-file { display: grid; gap: 12px; }
    .ans-thumb { display: block; border-radius: 12px; overflow: hidden; border: 1px solid var(--border); background: repeating-conic-gradient(rgba(127, 127, 127, .12) 0% 25%, transparent 0% 50%) 50% / 18px 18px; }
    .ans-thumb img { display: block; width: 100%; max-height: 380px; object-fit: contain; }
    .ans-filebar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .ans-ext { width: 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; flex: none; font-size: 11px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; color: var(--accent); background: rgba(20, 148, 136, .1); border: 1px solid rgba(20, 148, 136, .25); }
    .ans-filename { font-weight: 600; word-break: break-all; }
    .ans-filebar .btns { margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap; }

    .ans-side { display: grid; gap: 18px; position: sticky; top: 16px; }
    .ans-kv { display: grid; gap: 14px; padding: 18px 20px; }
    .ans-kv dt { font-size: 11.5px; letter-spacing: .08em; text-transform: uppercase; color: var(--text-muted); margin-bottom: 3px; font-weight: 600; }
    .ans-kv dd { margin: 0; font-size: 14.5px; word-break: break-word; }
    .ans-bar { height: 8px; border-radius: 99px; background: var(--surface-2); overflow: hidden; border: 1px solid var(--border); }
    .ans-bar span { display: block; height: 100%; background: linear-gradient(90deg, var(--primary-2), var(--accent)); border-radius: 99px; }
    .ans-nav { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; padding: 0 20px 20px; }
    .ans-nav .btn { justify-content: center; }
    .ans-nav .btn[aria-disabled="true"] { opacity: .4; pointer-events: none; }

    /* Answers list: avatar cell, file chip, and a card layout on phones */
    .ans-by { display: flex; align-items: center; gap: 10px; }
    .ans-by .ans-avatar { width: 34px; height: 34px; border-radius: 10px; font-size: 12px; box-shadow: none; }
    .ans-by small { display: block; color: var(--text-muted); }
    .ans-by > div, td.cell-first { white-space: nowrap; }
    .ans-chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12.5px; background: var(--surface-2); border: 1px solid var(--border); max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ans-clip { max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block; vertical-align: bottom; }

    @media (max-width: 980px) {
        .ans-layout { grid-template-columns: 1fr; }
        .ans-side { position: static; order: -1; }
    }
    @media (max-width: 720px) {
        .ans-hero { padding: 18px; }
        .ans-hero .ans-actions { margin-left: 0; width: 100%; }
        .ans-hero .ans-actions .btn, .ans-hero .ans-actions form { flex: 1; }
        .ans-hero .ans-actions form .btn { width: 100%; }
        .ans-fields { padding: 14px; grid-template-columns: 1fr; }
        .ans-filebar .btns { margin-left: 0; width: 100%; }
        .ans-filebar .btns .btn { flex: 1; justify-content: center; }

        table.cards thead { display: none; }
        table.cards, table.cards tbody, table.cards tr, table.cards td { display: block; width: 100%; }
        table.cards tr { padding: 14px 16px; border-bottom: 1px solid var(--border); }
        table.cards td { padding: 5px 0; border: 0; display: flex; gap: 12px; justify-content: space-between; align-items: baseline; text-align: right; }
        table.cards td::before { content: attr(data-label); flex: none; font-size: 11.5px; letter-spacing: .06em; text-transform: uppercase; color: var(--text-muted); text-align: left; }
        table.cards td.cell-first { justify-content: flex-start; text-align: left; }
        table.cards td.cell-first::before { display: none; }
        table.cards td.cell-actions { justify-content: flex-end; padding-top: 10px; }
        table.cards td.cell-actions::before { display: none; }
        .ans-clip { max-width: 180px; }
    }
    @media print {
        .sidebar, .topbar, .overlay, .ai-bg, .ans-actions, .ans-nav, .breadcrumb, .btn { display: none !important; }
        .ans-layout { grid-template-columns: 1fr; }
        .ans-side { position: static; order: 2; }
        .card { box-shadow: none !important; }
    }
</style>
