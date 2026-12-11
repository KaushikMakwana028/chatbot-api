<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<style>
    /* =========================================================================
       ChatApp Admin UI · FilterBook / AXIS Layout + ChatApp Indigo-Violet Theme
       ========================================================================= */
    :root {
        --font: 'Poppins', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
        --bs-body-font-family: var(--font);

        /* ChatApp App Brand Palette (Indigo #4F46E5 -> Violet #7C3AED, matches logo & colors.xml) */
        --brand: #4F46E5;
        --brand-hi: #6366F1;
        --brand-lo: #3730A3;
        --violet: #7C3AED;
        --link: #4F46E5;
        --btn: linear-gradient(135deg, #4F46E5 0%, #7C3AED 100%);
        --brand-glow: rgba(79, 70, 229, 0.36);

        --bg: #F5F7FF;
        --card: #FFFFFF;
        --ink: #0F172A;
        --mut: #64748B;
        --line: #E2E8F0;
        --soft: #F1F5F9;
        --tint: #EEF2FF;

        --green: #10B981;
        --green-bg: #D1FAE5;
        --amber: #D97706;
        --amber-bg: #FEF3C7;
        --red: #EF4444;
        --red-bg: #FEE2E2;
        --blue: #2563EB;
        --blue-bg: #DBEAFE;
        --purple: #7C3AED;
        --purple-bg: #EDE9FE;

        --sh: 0 1px 2px rgba(15, 23, 42, .04), 0 10px 28px -14px rgba(79, 70, 229, .18);
    }

    /* ChatApp True Black (#000000) Dark Theme */
    [data-theme="dark"] {
        --brand: #6366F1;
        --brand-hi: #818CF8;
        --brand-lo: #4F46E5;
        --link: #818CF8;
        --btn: linear-gradient(135deg, #6366F1 0%, #7C3AED 100%);

        --bg: #000000;
        --card: #0B0D14;
        --ink: #F8FAFC;
        --mut: #94A3B8;
        --line: #1E2235;
        --soft: #131624;
        --tint: rgba(99, 102, 241, 0.16);

        --green-bg: rgba(16, 185, 129, 0.16);
        --amber-bg: rgba(217, 119, 6, 0.18);
        --red-bg: rgba(239, 68, 68, 0.16);
        --blue-bg: rgba(37, 99, 235, 0.22);
        --purple-bg: rgba(124, 58, 237, 0.22);
        --sh: none;
    }

    * { box-sizing: border-box; }

    html, body {
        overflow-x: clip;
    }

    body {
        font-family: var(--font);
        font-size: 13.5px;
        font-weight: 400;
        line-height: 1.5;
        color: var(--ink);
        background: var(--bg);
        -webkit-font-smoothing: antialiased;
        transition: background .25s ease, color .25s ease;
        margin: 0;
        padding: 0;
    }

    button, input, select, textarea { font-family: inherit; }
    h1, h2, h3, h4, h5, h6 { font-family: var(--font); color: var(--ink); }

    /* ── App Shell ── */
    .app { display: flex; min-height: 100vh; position: relative; }

    .ov {
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, .55);
        backdrop-filter: blur(2px);
        opacity: 0;
        pointer-events: none;
        transition: opacity .28s ease;
        z-index: 1040;
    }
    .ov.on { opacity: 1; pointer-events: auto; }

    /* ── Fixed Floating Rounded Sidebar on Desktop (Never scrolls with page!) ── */
    .side {
        width: 252px;
        position: fixed;
        top: 12px;
        left: 12px;
        bottom: 12px;
        height: calc(100vh - 24px);
        background: var(--card);
        border: 1px solid var(--line);
        border-radius: 24px;
        padding: 16px 12px 14px;
        display: flex;
        flex-direction: column;
        box-shadow: var(--sh);
        overflow: hidden;
        z-index: 1050;
        transition: transform .36s cubic-bezier(.2, .8, .2, 1), background .25s, border-color .25s;
    }
    .side > * { flex-shrink: 0; }

    .brand {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 2px 6px 14px;
        text-decoration: none;
    }
    .brand-badge {
        width: 38px;
        height: 38px;
        border-radius: 12px;
        background: var(--btn);
        color: #fff;
        display: grid;
        place-items: center;
        font-size: 17px;
        box-shadow: 0 6px 14px -4px var(--brand-glow);
        flex-shrink: 0;
    }
    .wm {
        font-size: 19px;
        font-weight: 700;
        letter-spacing: -.02em;
        color: var(--brand);
        line-height: 1.05;
    }
    .wm-sub {
        display: block;
        font-size: 10px;
        font-weight: 600;
        letter-spacing: .1em;
        text-transform: uppercase;
        color: var(--mut);
    }
    .sx {
        display: none;
        margin-left: auto;
        width: 32px;
        height: 32px;
        border-radius: 9px;
        border: 1px solid var(--line);
        background: var(--card);
        color: var(--mut);
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
    .sx:hover { background: var(--soft); color: var(--ink); }

    .lbl {
        font-size: 10px;
        font-weight: 600;
        letter-spacing: .12em;
        color: var(--mut);
        padding: 8px 12px 3px;
        text-transform: uppercase;
    }
    .menu {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        scrollbar-width: none;
        display: flex;
        flex-direction: column;
    }
    .menu::-webkit-scrollbar { display: none; }
    .menu a {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 9px 12px;
        border-radius: 12px;
        color: var(--mut);
        font-size: 13px;
        font-weight: 500;
        text-decoration: none;
        margin-bottom: 2px;
        transition: background .18s, color .18s, transform .2s;
    }
    .menu a i:first-child { font-size: 15px; width: 18px; text-align: center; transition: transform .2s; }
    .menu a:hover { background: var(--soft); color: var(--ink); }
    .menu a:hover i:first-child { transform: scale(1.08); color: var(--brand); }
    .menu a[aria-current="page"],
    .menu a.active {
        background: var(--btn);
        color: #fff !important;
        font-weight: 600;
        box-shadow: 0 8px 18px -8px rgba(79, 70, 229, .7);
    }
    .menu a[aria-current="page"] i,
    .menu a.active i { color: #fff !important; }

    .bd {
        margin-left: auto;
        background: var(--tint);
        color: var(--link);
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        padding: 0 8px;
        line-height: 20px;
        min-width: 24px;
        text-align: center;
    }
    .bd.r { background: var(--red-bg); color: var(--red); }
    [aria-current="page"] .bd,
    .menu a.active .bd { background: rgba(255, 255, 255, .24); color: #fff; }

    /* ── Sidebar Bottom Admin Card ── */
    .sb { margin-top: auto; padding-top: 10px; }
    .me {
        display: flex;
        align-items: center;
        gap: 10px;
        border: 1px solid var(--line);
        border-radius: 14px;
        padding: 10px;
        background: var(--card);
        color: inherit;
        cursor: pointer;
        position: relative;
        transition: background .15s ease;
    }
    .me:hover { background: var(--soft); }
    .me .av {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        object-fit: cover;
        display: grid;
        place-items: center;
        font-size: 12px;
        font-weight: 700;
        flex: none;
        background: var(--btn);
        color: #fff;
    }
    .me b {
        display: block;
        font-weight: 600;
        font-size: 13px;
        line-height: 1.3;
        color: var(--ink);
        max-width: 126px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .me small {
        display: block;
        color: var(--mut);
        font-size: 11px;
        max-width: 126px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .user-dropdown-pane {
        position: absolute;
        bottom: calc(100% + 8px);
        left: 0;
        right: 0;
        background: var(--card);
        border: 1px solid var(--line);
        border-radius: 16px;
        box-shadow: 0 12px 32px rgba(0, 0, 0, .2);
        padding: 8px;
        display: none;
        z-index: 1060;
    }
    .user-dropdown-pane.show { display: block; animation: dropPop .18s ease-out; }
    @keyframes dropPop { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
    .user-dropdown-pane a {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 9px 12px;
        border-radius: 10px;
        color: var(--ink);
        font-size: 12.5px;
        font-weight: 500;
        text-decoration: none;
        transition: background .15s;
    }
    .user-dropdown-pane a:hover { background: var(--soft); color: var(--brand); }
    .user-dropdown-pane hr { margin: 6px 0; border: 0; border-top: 1px solid var(--line); }
    .user-dropdown-pane a.danger-link { color: var(--red); }
    .user-dropdown-pane a.danger-link:hover { background: var(--red-bg); }

    /* ── Main Content & Topbar (Offset cleanly for fixed desktop sidebar) ── */
    .main { flex: 1; min-width: 0; margin-left: 276px; padding: 18px 28px 40px 10px; display: flex; flex-direction: column; }
    .top { display: flex; align-items: center; gap: 10px; margin-bottom: 22px; }
    .crumb { color: var(--mut); font-size: 13px; margin-right: auto; display: flex; align-items: center; gap: 6px; min-width: 0; }
    .crumb b { color: var(--ink); font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .chip, .ibtn {
        background: var(--card);
        border: 1px solid var(--line);
        border-radius: 14px;
        box-shadow: var(--sh);
        height: 42px;
        padding: 0 15px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        position: relative;
        font-size: 13px;
        font-weight: 500;
        color: var(--ink);
        text-decoration: none;
        cursor: pointer;
        transition: transform .18s, background .18s, border-color .18s;
    }
    .ibtn { width: 42px; padding: 0; justify-content: center; flex: none; }
    .chip:hover, .ibtn:hover { transform: translateY(-1px); border-color: var(--brand); color: var(--brand); }
    .dot {
        position: absolute;
        top: -4px;
        right: -3px;
        background: var(--red);
        color: #fff;
        border-radius: 10px;
        font-size: 10px;
        padding: 0 5px;
        line-height: 16px;
        font-weight: 600;
    }
    .btn-p {
        background: var(--btn);
        color: #fff !important;
        border: 0;
        border-radius: 14px;
        height: 42px;
        padding: 0 18px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none !important;
        box-shadow: 0 8px 18px -8px rgba(79, 70, 229, .7);
        transition: transform .18s, box-shadow .18s;
        white-space: nowrap;
        cursor: pointer;
    }
    .btn-p:hover { transform: translateY(-1px); box-shadow: 0 12px 22px -8px rgba(79, 70, 229, .82); color: #fff !important; }

    .adm-page-content { flex: 1; }
    .adm-footer {
        margin-top: 28px;
        padding-top: 14px;
        border-top: 1px solid var(--line);
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 8px;
        font-size: 12px;
        color: var(--mut);
    }

    /* ── FilterBook Hero, Sparkline KPI Cards, Segmented Switch & Quick Tiles ── */
    .hello { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; margin-bottom: 22px; flex-wrap: wrap; }
    .hello h1 { font-size: clamp(22px, 3vw, 30px); font-weight: 700; letter-spacing: -.02em; line-height: 1.2; margin: 4px 0 6px; color: var(--ink); }
    .hello p { margin: 0; max-width: 660px; line-height: 1.6; color: var(--mut); font-size: 13.5px; }
    .card2 { background: var(--card); border: 1px solid var(--line); border-radius: 22px; box-shadow: var(--sh); padding: 22px 24px; color: var(--ink); height: 100%; transition: box-shadow .25s, border-color .25s; }

    .kpi {
        --c: var(--brand);
        padding: 18px;
        border-radius: 20px;
        height: 100%;
        background: var(--card);
        border: 1px solid var(--line);
        box-shadow: var(--sh);
        position: relative;
        overflow: hidden;
        transition: transform .22s, box-shadow .22s;
    }
    .kpi:hover { transform: translateY(-3px); box-shadow: 0 12px 30px -10px rgba(79, 70, 229, .24); }
    .k2 { --c: var(--blue); }
    .k3 { --c: var(--purple); }
    .k4 { --c: var(--amber); }
    .k5 { --c: #0891B2; }

    .ic {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        display: inline-grid;
        place-items: center;
        background: color-mix(in srgb, var(--c) 15%, transparent);
        color: var(--c);
        margin-right: 8px;
        font-size: 14px;
        flex: none;
    }
    .kpi .v { font-size: 28px; font-weight: 600; letter-spacing: -.01em; line-height: 1.2; margin: 12px 0 4px; color: var(--ink); }
    .good { color: var(--green); font-weight: 600; }
    .bad { color: var(--red); font-weight: 600; }
    .sm { font-size: 12px; }
    .xs { font-size: 11px; }
    .mut { color: var(--mut); }

    .kpi svg {
        width: 100%;
        height: 40px;
        margin-top: 8px;
        display: block;
        clip-path: inset(-4px 100% -4px -4px);
        transition: clip-path 1.1s cubic-bezier(.2, .8, .2, 1) .15s;
    }
    .kpi.ready svg { clip-path: inset(-4px -4px); }
    .spk { fill: none; stroke: var(--c); stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }

    .kpi.on {
        background: var(--btn);
        color: #fff;
        border-color: transparent;
        box-shadow: 0 12px 28px -10px rgba(79, 70, 229, .7);
    }
    .kpi.on .mut, .kpi.on .good, .kpi.on .bad, .kpi.on .v { color: #fff !important; opacity: .96; }
    .kpi.on .ic { background: rgba(255, 255, 255, .22); color: #fff; }
    .kpi.on .spk { stroke: #fff; }

    .h { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 14px; flex-wrap: wrap; }
    .h b { display: block; font-size: 15px; font-weight: 600; line-height: 1.4; color: var(--ink); }
    .h small { color: var(--mut); font-size: 12px; }

    .seg { display: inline-flex; background: var(--soft); border: 1px solid var(--line); border-radius: 12px; padding: 3px; flex: none; }
    .seg button {
        border: 0;
        background: none;
        padding: 5px 12px;
        border-radius: 9px;
        color: var(--mut);
        font-size: 12px;
        font-weight: 500;
        cursor: pointer;
        transition: .2s;
    }
    .seg button.on { background: var(--card); color: var(--ink); font-weight: 600; box-shadow: 0 1px 3px rgba(0,0,0,.1); }

    .qb-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .qb {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 13px;
        border-radius: 14px;
        border: 1px solid var(--line);
        background: var(--soft);
        text-decoration: none;
        font-size: 12.5px;
        font-weight: 600;
        color: var(--ink);
        transition: all .18s ease;
    }
    .qb-ico {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: var(--tint);
        color: var(--brand);
        display: grid;
        place-items: center;
        font-size: 14px;
        flex: none;
        transition: all .18s ease;
    }
    .qb:hover { border-color: var(--brand); background: var(--tint); color: var(--brand); transform: translateY(-1px); }
    .qb:hover .qb-ico { background: var(--brand); color: #fff; }

    .stat-row { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--line); font-size: 13px; }
    .stat-row:last-child { border-bottom: 0; padding-bottom: 0; }
    .stat-pill { border-radius: 20px; font-size: 11.5px; font-weight: 600; padding: 3px 10px; }
    .spin-anim { display: inline-block; animation: caSpin .75s linear infinite; }
    @keyframes caSpin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }

    @media (max-width: 575px) {
        .card2 { padding: 16px; border-radius: 18px; }
        .kpi { padding: 14px; border-radius: 18px; }
        .kpi .v { font-size: 24px; }
        .qb-grid { grid-template-columns: 1fr; }
    }

    /* ── Login Page Styles ── */
    .ca-login-body { min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1.25rem; position: relative; }
    .ca-login-theme-btn { position: fixed; top: 18px; right: 18px; z-index: 10; }
    .ca-login-card {
        background: var(--card);
        border-radius: 24px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, .04), 0 22px 44px -18px rgba(79, 70, 229, .28);
        width: 100%;
        max-width: 430px;
        overflow: hidden;
        border: 1px solid var(--line);
    }
    .ca-login-header { background: var(--tint); padding: 2.25rem 1.75rem 1.75rem; text-align: center; border-bottom: 1px solid var(--line); }
    .ca-login-badge {
        background: var(--btn);
        color: #fff;
        width: 56px;
        height: 56px;
        border-radius: 16px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.55rem;
        box-shadow: 0 10px 22px -6px rgba(79, 70, 229, .55);
        margin-bottom: 0.9rem;
    }
    .ca-login-header h1 { font-size: 1.45rem; font-weight: 700; margin: 0 0 4px; letter-spacing: -0.02em; }
    .ca-login-header p { color: var(--mut); font-size: 0.84rem; margin: 0; }
    .ca-login-form-wrap { padding: 1.85rem 1.75rem 1.75rem; }
    .ca-form-label { display: block; font-size: 0.76rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--mut); margin-bottom: 0.45rem; }
    .ca-input-wrap { position: relative; }
    .ca-input-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--mut); font-size: 1rem; pointer-events: none; }
    .ca-input-ps {
        padding-left: 42px !important;
        height: 46px;
        border-radius: 12px !important;
        border-color: var(--line) !important;
        background: var(--soft) !important;
        color: var(--ink) !important;
        font-size: 0.92rem;
    }
    .ca-input-ps:focus { background: var(--card) !important; border-color: var(--brand) !important; box-shadow: 0 0 0 4px rgba(79, 70, 229, .16) !important; }
    .ca-input-pe { padding-right: 44px !important; }
    .ca-eye-btn { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); border: 0; background: transparent; color: var(--mut); width: 34px; height: 34px; border-radius: 8px; display: grid; place-items: center; cursor: pointer; }
    .ca-eye-btn:hover { color: var(--brand); }
    .ca-btn-submit {
        background: var(--btn);
        border: 0;
        color: #fff;
        font-weight: 600;
        font-size: 0.95rem;
        height: 48px;
        border-radius: 12px;
        width: 100%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        box-shadow: 0 8px 20px -6px rgba(79, 70, 229, .65);
        cursor: pointer;
        transition: transform .18s, box-shadow .18s;
    }
    .ca-btn-submit:hover { transform: translateY(-1px); box-shadow: 0 12px 24px -6px rgba(79, 70, 229, .75); }
    .ca-cred-hint { margin-top: 1.25rem; background: var(--soft); border: 1px dashed var(--line); border-radius: 12px; padding: 0.75rem 0.9rem; font-size: 0.78rem; color: var(--mut); }

    /* ── Dark Mode Form & SweetAlert2 Alignment ── */
    [data-theme="dark"] .form-control,
    [data-theme="dark"] .form-select { background-color: var(--soft); border-color: var(--line); color: var(--ink); }
    [data-theme="dark"] .form-control:focus,
    [data-theme="dark"] .form-select:focus { background-color: var(--card); border-color: var(--brand); color: var(--ink); }
    [data-theme="dark"] .btn-close { filter: invert(1) grayscale(100%) brightness(200%); }
    .swal2-popup:not(.swal2-toast) { border-radius: 20px !important; font-family: var(--font) !important; background: var(--card) !important; color: var(--ink) !important; border: 1px solid var(--line) !important; }
    .swal2-popup .swal2-html-container { color: var(--mut) !important; font-size: 13.5px !important; }
    .swal2-popup .swal2-input { background: var(--soft) !important; color: var(--ink) !important; border: 1px solid var(--line) !important; border-radius: 12px !important; font-size: 13px !important; }
    .swal2-popup.swal2-toast { font-family: var(--font) !important; border-radius: 14px !important; border: 1px solid var(--line) !important; border-left: 4px solid var(--brand) !important; background: var(--card) !important; color: var(--ink) !important; box-shadow: 0 14px 34px -10px rgba(15, 23, 42, .22) !important; }
    .swal2-styled.swal2-confirm { background: var(--btn) !important; border-radius: 10px !important; font-weight: 600 !important; }
    .swal2-styled.swal2-cancel { background: var(--soft) !important; color: var(--ink) !important; border: 1px solid var(--line) !important; border-radius: 10px !important; font-weight: 600 !important; }

    /* ── FilterBook / AXIS List & Detail Components ── */
    .ax-wrap { width: 100%; max-width: 100%; padding: 0 0 12px; }
    .ax-head { display: flex; flex-wrap: wrap; gap: 16px; align-items: flex-end; justify-content: space-between; margin-bottom: 22px; }
    .ax-head-left { display: flex; align-items: center; gap: 14px; min-width: 0; }
    .ax-head-avatar {
        flex: 0 0 54px; width: 54px; height: 54px; border-radius: 16px;
        background: var(--tint); color: var(--brand); border: 1px solid var(--line);
        display: grid; place-items: center; font-weight: 700; font-size: 20px; overflow: hidden;
    }
    .ax-head-avatar.round { border-radius: 50%; background: var(--btn); color: #fff; border: none; box-shadow: 0 8px 20px -6px rgba(79, 70, 229, .5); }
    .ax-head-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .ax-head-title { min-width: 0; }
    .ax-head-title h1 { font-size: clamp(22px, 3vw, 28px); font-weight: 700; letter-spacing: -.02em; margin: 0 0 4px; line-height: 1.2; }
    .ax-head-title p { color: var(--mut); font-size: 13.5px; margin: 0; }
    .ax-head-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }

    .ax-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        background: var(--card); color: var(--ink) !important; border: 1px solid var(--line);
        border-radius: 12px; padding: 9px 16px; font-size: 13px; font-weight: 600;
        text-decoration: none !important; cursor: pointer; transition: all .16s ease; white-space: nowrap;
    }
    .ax-btn:hover { background: var(--soft); color: var(--brand) !important; border-color: var(--brand); }
    .ax-btn.primary { background: var(--btn); color: #fff !important; border-color: transparent; box-shadow: 0 8px 18px -8px rgba(79, 70, 229, .75); }
    .ax-btn.del { color: var(--red) !important; border-color: rgba(239, 68, 68, .35); }
    .ax-btn.del:hover { background: var(--red); border-color: var(--red); color: #fff !important; }
    .ax-btn.ok { color: var(--green) !important; border-color: rgba(16, 185, 129, .35); }
    .ax-btn.ok:hover { background: var(--green); border-color: var(--green); color: #fff !important; }

    .ax-acts { display: inline-flex; gap: 6px; justify-content: flex-end; align-items: center; }
    .ax-act-btn {
        width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center;
        color: var(--mut); background: var(--card); border: 1px solid var(--line); font-size: 14px;
        text-decoration: none !important; transition: all .15s ease; cursor: pointer; padding: 0;
    }
    .ax-act-btn:hover { background: var(--tint); color: var(--brand); border-color: var(--brand); }
    .ax-act-btn.view:hover { background: var(--blue-bg); color: var(--blue); border-color: rgba(37, 99, 235, .4); }
    .ax-act-btn.warn:hover { background: var(--amber-bg); color: var(--amber); border-color: rgba(217, 119, 6, .4); }
    .ax-act-btn.ok:hover { background: var(--green-bg); color: var(--green); border-color: rgba(16, 185, 129, .4); }
    .ax-act-btn.del:hover { background: var(--red-bg); color: var(--red); border-color: rgba(239, 68, 68, .4); }

    .ax-panel { background: var(--card); border: 1px solid var(--line); border-radius: 22px; box-shadow: var(--sh); overflow: hidden; margin-bottom: 22px; }
    .ax-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 15px 20px; border-bottom: 1px solid var(--line); background: var(--soft); }
    .ax-panel-head-left { display: flex; align-items: center; gap: 10px; }
    .ax-panel-ico { width: 34px; height: 34px; border-radius: 10px; background: var(--tint); color: var(--brand); display: grid; place-items: center; font-size: 14px; flex-shrink: 0; }
    .ax-panel-head h3 { margin: 0; font-size: 15px; font-weight: 700; }
    .ax-panel-count { font-size: 12px; font-weight: 600; padding: 4px 11px; background: var(--tint); color: var(--brand); border-radius: 999px; }
    .ax-panel-body { padding: 18px 20px; }

    .ax-cards-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 22px; }
    .ax-info-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 0; border-bottom: 1px dashed var(--line); font-size: 13px; }
    .ax-info-row:first-child { padding-top: 0; }
    .ax-info-row:last-child { border-bottom: 0; padding-bottom: 0; }
    .ax-info-label { display: flex; align-items: center; gap: 8px; color: var(--mut); font-weight: 500; }
    .ax-info-val { font-weight: 600; color: var(--ink); text-align: right; word-break: break-word; }

    .ax-toolbar { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; padding: 14px 20px; border-bottom: 1px solid var(--line); background: var(--card); }
    .ax-search { flex: 1 1 240px; display: flex; align-items: center; gap: 10px; border: 1px solid var(--line); border-radius: 12px; padding: 0 14px; height: 42px; background: var(--soft); transition: .2s; }
    .ax-search:focus-within { border-color: var(--brand); background: var(--card); box-shadow: 0 0 0 3px var(--tint); }
    .ax-search i { color: var(--mut); font-size: 14px; }
    .ax-search input { border: 0; outline: 0; flex: 1; font-size: 13px; background: transparent; color: var(--ink); min-width: 0; }
    .ax-filter-select { height: 42px; border: 1px solid var(--line); border-radius: 12px; padding: 0 14px; font-size: 13px; background-color: var(--card); color: var(--ink); outline: none; cursor: pointer; }
    .ax-filter-select:focus { border-color: var(--brand); }

    .ax-status { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 600; padding: 4px 11px; border-radius: 999px; white-space: nowrap; width: fit-content; }
    .ax-status-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    .ax-status.active { background: var(--green-bg); color: var(--green); }
    .ax-status.inactive { background: var(--red-bg); color: var(--red); }
    .ax-status.pending { background: var(--amber-bg); color: var(--amber); }

    .ax-cols { display: grid; gap: 14px; align-items: center; padding: 0 20px; height: 42px; font-size: 11px; font-weight: 600; letter-spacing: .08em; color: var(--mut); text-transform: uppercase; background: var(--soft); border-bottom: 1px solid var(--line); }
    .ax-row { display: grid; gap: 14px; align-items: center; padding: 12px 20px; min-height: 62px; border-bottom: 1px solid var(--line); transition: background .15s ease; }
    .ax-row:hover { background: var(--soft); }
    .ax-row:last-child { border-bottom: 0; }

    .ax-who { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .ax-who .av { width: 40px; height: 40px; border-radius: 50%; display: grid; place-items: center; font-size: 12.5px; font-weight: 700; flex: none; object-fit: cover; }
    .a0 { background: #E0E7FF; color: #4338CA; }
    .a1 { background: #D1FAE5; color: #047857; }
    .a2 { background: #FEF3C7; color: #B45309; }
    .a3 { background: #DBEAFE; color: #1D4ED8; }
    .a4 { background: #EDE9FE; color: #6D28D9; }
    [data-theme="dark"] .a0 { background: rgba(99,102,241,.22); color: #A5B4FC; }
    [data-theme="dark"] .a1 { background: rgba(16,185,129,.22); color: #6EE7B7; }
    [data-theme="dark"] .a2 { background: rgba(245,158,11,.22); color: #FCD34D; }
    [data-theme="dark"] .a3 { background: rgba(59,130,246,.22); color: #93C5FD; }
    [data-theme="dark"] .a4 { background: rgba(139,92,246,.22); color: #C4B5FD; }

    .ax-who-txt { min-width: 0; }
    .ax-who-name { display: block; font-weight: 600; font-size: 13.5px; color: var(--ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-decoration: none; }
    .ax-who-name:hover { color: var(--brand); }
    .ax-who-sub { display: block; font-size: 12px; color: var(--mut); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .ax-foot { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px 14px; padding: 13px 20px; background: var(--card); border-top: 1px solid var(--line); font-size: 12.5px; color: var(--mut); }
    .ax-foot .pagination { margin: 0; gap: 4px; }
    .ax-foot .page-link { min-width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center; padding: 0 8px; border-radius: 10px !important; border: 1px solid var(--line); background: var(--card); color: var(--ink); font-size: 12.5px; font-weight: 600; }
    .ax-foot .page-link:hover { background: var(--tint); color: var(--brand); border-color: var(--brand); }
    .ax-foot .page-item.active .page-link { background: var(--btn); color: #fff; border-color: transparent; box-shadow: 0 4px 12px -4px rgba(79, 70, 229, .65); }
    .ax-foot .page-item.disabled .page-link { background: var(--soft); color: var(--mut); opacity: .6; }

    .ax-empty { padding: 52px 20px; text-align: center; }
    .ax-empty-ico { width: 64px; height: 64px; border-radius: 50%; background: var(--tint); color: var(--brand); display: grid; place-items: center; font-size: 26px; margin: 0 auto 14px; }
    .ax-empty h4 { font-size: 16px; font-weight: 700; margin: 0 0 6px; }
    .ax-empty p { font-size: 13px; color: var(--mut); margin: 0; }

    @media (max-width: 960px) {
        .ax-head { flex-direction: column; align-items: stretch; }
        .ax-head-actions { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }
        .ax-head-actions .ax-btn.full-mob { grid-column: 1 / -1; }
        .ax-cols { display: none !important; }
        .ax-row {
            grid-template-columns: 1fr !important;
            gap: 8px;
            padding: 14px 16px;
            margin: 10px 12px;
            border: 1px solid var(--line);
            border-radius: 16px;
            background: var(--card);
        }
        .ax-row:last-child { border-bottom: 1px solid var(--line); }
        .ax-cards-grid { grid-template-columns: 1fr; }
        .ax-foot { flex-direction: column; text-align: center; }
    }

    /* ── Mobile Bottom Dock Navigation (< 992px · Exact FilterBook/AXIS Glass Pill Dock) ── */
    .fb-bottom-bar {
        display: none;
        position: fixed;
        bottom: max(12px, env(safe-area-inset-bottom));
        left: 12px;
        right: 12px;
        max-width: 480px;
        margin: 0 auto;
        z-index: 1030;
        background: rgba(255, 255, 255, .94);
        backdrop-filter: blur(18px);
        -webkit-backdrop-filter: blur(18px);
        border: 1px solid var(--line);
        border-radius: 22px;
        padding: 6px;
        box-shadow: 0 12px 32px -8px rgba(15, 23, 42, .16), 0 4px 16px -6px rgba(79, 70, 229, .24);
        transition: background .25s ease, border-color .25s ease;
    }
    [data-theme="dark"] .fb-bottom-bar { background: rgba(11, 13, 20, .94); border-color: var(--line); box-shadow: 0 14px 36px rgba(0, 0, 0, .72); }
    .fb-bot-nav-inner { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 4px; align-items: stretch; }
    .fb-bot-nav-item { border: 0; background: transparent; text-decoration: none !important; color: var(--mut); display: flex; align-items: stretch; justify-content: center; padding: 0; min-width: 0; cursor: pointer; -webkit-tap-highlight-color: transparent; }
    .fb-bot-nav-pill {
        width: 100%;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 3px;
        padding: 7px 4px 6px;
        border-radius: 16px;
        font-size: 10.5px;
        font-weight: 600;
        line-height: 1.15;
        letter-spacing: -0.01em;
        color: inherit;
        position: relative;
        transition: background .2s ease, color .2s ease, transform .15s ease, box-shadow .2s ease;
    }
    .fb-bot-nav-pill > span { display: block; max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .fb-bot-nav-pill i { font-size: 15px; line-height: 1; }
    .fb-bot-nav-item:hover .fb-bot-nav-pill { background: var(--soft); color: var(--ink); }
    .fb-bot-nav-item:active .fb-bot-nav-pill { transform: scale(0.95); }
    .fb-bot-nav-item.active .fb-bot-nav-pill { background: var(--btn); color: #fff !important; box-shadow: 0 8px 18px -6px rgba(79, 70, 229, .65); }

    /* ── Responsive Breakpoints (< 992px Mobile & Tablet) ── */
    @media (max-width: 991px) {
        .side {
            position: fixed;
            top: 0;
            left: 0;
            bottom: auto;
            margin: 12px;
            height: calc(100% - 24px);
            z-index: 1050;
            transform: translateX(-120%);
            box-shadow: 0 12px 40px rgba(0, 0, 0, .35);
        }
        .side.open { transform: none; }
        .sx { display: inline-flex; }
        .main { margin-left: 0; padding: 14px 14px calc(94px + env(safe-area-inset-bottom)); }
        .top { gap: 8px; margin-bottom: 16px; }
        .fb-bottom-bar { display: block; }
    }

    @media (max-width: 374px) {
        .fb-bottom-bar { left: 8px; right: 8px; border-radius: 18px; padding: 5px; }
        .fb-bot-nav-pill { font-size: 9.5px; padding: 6px 2px 5px; border-radius: 13px; }
    }
</style>
