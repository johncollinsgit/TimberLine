<style>
    :root { color-scheme: light; --ink: #213c31; --muted: #53645a; --brown: #755633; --rule: #d5d9ca; --paper: #fffdf6; --forest: #214537; --tint: #f2f1e6; --serif: "Baskervville", "Iowan Old Style", "Palatino Linotype", Georgia, serif; --sans: "DM Sans", "Avenir Next", Avenir, "Segoe UI", Arial, sans-serif; }
    *,*::before,*::after { box-sizing:border-box; }
    body { color:var(--ink); background:#f4f3e9; margin:0; font:16px/1.45 var(--sans); -webkit-font-smoothing:antialiased; }
    h1,h2,h3,p,ul,dl,dd,figure { margin:0; }
    a,button,summary { -webkit-tap-highlight-color:transparent; }
    a { color:var(--forest); text-underline-offset:.18em; }
    button,a,summary { font-family:inherit; }
    button, summary { cursor:pointer; }
    :focus-visible { outline:3px solid #9a6833; outline-offset:3px; }
    button { color:inherit; }
    [hidden]{ display:none!important; }
    .sr-only { position:absolute; height:1px; width:1px; overflow:hidden; clip-path:inset(50%); white-space:nowrap; }
    .page { width:min(1052px, 100% - 56px); margin:0 auto 42px; }
    .top { min-height:68px; display:flex; align-items:center; justify-content:space-between; gap:20px; }
    .brand { display:flex; align-items:baseline; flex-wrap:wrap; gap:.65em; }
    .brand strong { font:600 22px/1.1 var(--serif); letter-spacing:-.055em; }
    .brand span { color:var(--muted); font-size:13px; border-left:1px solid #a6b1a1; padding-left:.85em; }
    .packing-search { max-width:455px; flex:1 1 200px; }
    .packing-search input[type=search] { background:#eaf0e4!important; border-color:#bacaba!important; }
    .packing-search .eb-search-option { min-height:48px; }
    .packing-search .eb-search-icon { color:#35553d; background:#f2f5ec; }
    .packing-search .eb-search-panel { z-index:2; }
    @media screen and (min-width:651px) {
        .packing-search .eb-search-panel {
            left:0;
            width:100%;
            max-height:calc(100dvh - 7.5rem);
            transform:none;
            display:flex;
            flex-direction:column;
        }
        .packing-search .eb-search-panel > :not(.eb-search-list) { flex:none; }
        .packing-search .eb-search-list { min-height:0; }
    }
    [data-packing-focus]:focus { outline:2px solid #527355; outline-offset:-2px; background-color:#edf3e5; }
    @media screen and (max-width:710px) {
        .page .top { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:6px 10px; padding:6px 0 10px; }
        .packing-search kbd,.packing-search .eb-search-footer { display:none; }
        .packing-search .eb-search-list { padding-bottom:max(12px,env(safe-area-inset-bottom)); }
        .packing-search { grid-area:2/1/3/-1; max-width:none; }
        .top .nav-link { grid-area:1/2; }
    }
    .nav-link { display:inline-flex; align-items:center; gap:.5em; min-height:40px; font-size:14px; font-weight:650; }
    .nav-link::before { content:"‹"; font:600 1.5em/1 var(--serif); }
    .hero { position:relative; isolation:isolate; overflow:hidden; min-height:138px; display:flex; flex-direction:column; align-items:flex-start; justify-content:center; padding:18px clamp(18px,3vw,38px); border:1px solid #bfc9b4; border-radius:14px 14px 4px 4px; background:#efefde; }
    .hero-art { position:absolute; inset:0; width:100%; height:100%; z-index:-2; object-fit:cover; object-position:50% 50%; }
    .hero::before { content:""; position:absolute; inset:0; z-index:-1; background:linear-gradient(90deg,rgba(252,249,235,.98),rgba(252,249,235,.88) 32%,rgba(250,249,229,.1) 72%); }
    h1 { font:500 clamp(37px,4.3vw,57px)/1 var(--serif); letter-spacing:-.055em; }
    .hero-meta { display:flex; flex-wrap:wrap; align-items:center; gap:.2em .65em; font-size:14px; font-weight:600; margin-top:9px; }
    .hero-meta > * + *::before { content:"·"; margin-right:.65em; }
    .order-grid { display:grid; grid-template-columns:minmax(0,1.62fr) minmax(250px,.85fr); gap:18px; align-items:start; margin-top:16px; }
    .order-grid { grid-template-areas:"items shipping"; }
    .items-panel { grid-area:items; }
    .ship { grid-area:shipping; }
    .panel { border:1px solid #ccd1c1; background:var(--paper); border-radius:8px; overflow:hidden; }
    .items-head { display:flex; align-items:baseline; justify-content:space-between; gap:16px; padding:17px 23px 12px; }
    h2, .dialog-title { font:600 26px/1.12 var(--serif); letter-spacing:-.047em; }
    .line-count,.quantity-head,.item-meta,.ship-note,.slip-note,.quiet,.notice,.label { color:var(--muted); font-size:13px; }
    .column-head { margin:0 23px; border-block:1px solid var(--rule); padding:5px 0; display:flex; justify-content:space-between; color:var(--muted); font-size:12px; font-weight:650; }
    .column-head span:last-child { min-width:35px; text-align:center; }
    .item-list { list-style:none; padding:0 23px; }
    .item { padding:10px 0; }
    .item+.item { border-top:1px solid var(--rule); }
    .item-heading { display:grid; grid-template-columns:minmax(0,1fr) 36px; gap:14px; align-items:baseline; }
    .item-title { font-size:16px; font-weight:680; line-height:1.26; overflow-wrap:anywhere; }
    .qty { display:block; text-align:center; align-self:start; border:1px solid #d8ddcd; background:#f1f3e9; min-width:30px; padding:0 5px; border-radius:5px; font:650 15px/1.55 var(--sans); font-variant-numeric:tabular-nums; }
    .item-meta { margin-top:1px; padding-right:48px; overflow-wrap:anywhere; }
    .choices { display:grid; gap:2px; border-left:2px solid #b98553; margin:6px 0 0 2px; padding:0 0 0 11px; }
    .choices div { display:flex; align-items:baseline; column-gap:8px; flex-wrap:wrap; }
    .choices dt { font-size:12px; color:var(--brown); }
    .choices dd { font-size:14px; font-weight:650; overflow-wrap:anywhere; }
    .actions { display:flex; align-items:center; flex-wrap:wrap; gap:5px 13px; padding:6px 23px; border-top:1px solid var(--rule); background:#f8f7ed; }
    .text-btn { appearance:none; border:0; background:transparent; text-align:left; padding:5px 0; min-height:37px; display:inline-flex; align-items:center; gap:6px; color:var(--forest); font:650 13px/1.3 var(--sans); text-decoration:underline; text-underline-offset:.22em; cursor:pointer; }
    .ship-art { width:100%; height:clamp(106px,9.2vw,135px); display:block; object-fit:cover; object-position:50% 62%; border-bottom:1px solid #cbcbb8; }
    .ship-body { padding:16px 19px 18px; }
    .ship-status { display:block; color:var(--ink); font-size:15px; font-weight:650; margin:10px 0 2px; }
    .ship-note { margin:.35em 0 .65em; overflow-wrap:anywhere; }
    .button { background:var(--forest); color:#fffef5; display:inline-flex; align-items:center; justify-content:center; gap:.6em; appearance:none; border:1px solid var(--forest); border-radius:6px; padding:9px 14px; min-height:40px; font:650 14px/1.25 var(--sans); text-decoration:none; text-align:center; cursor:pointer; }
    .button:hover { background:#335c45; }
    .ship-body .button { width:100%; margin:4px 0; }
    .ship-links { display:flex; flex-wrap:wrap; gap:0 14px; }
    .tracking-box { font-size:13px; margin:7px 0; }
    .tracking-box summary { color:var(--muted); padding:4px 0; }
    .tracking-box p { overflow-wrap:anywhere; }
    .notice { padding:7px 23px 14px; }
    .support { margin-top:13px; padding:10px 15px; font-size:14px; }
    .support summary { font-weight:650; }
    .support .item-list { padding:6px 0 0; }
    .preview-foot { color:var(--muted); font-size:12px; margin:13px 3px 0; }
    dialog { color:var(--ink); background:var(--paper); border:1px solid #879883; border-radius:10px; padding:0; width:min(510px, calc(100% - 30px)); max-height:88vh; }
    dialog::backdrop { background:rgba(17,37,29,.54); }
    .dialog-head { padding:16px 20px; border-bottom:1px solid var(--rule); display:flex; align-items:center; justify-content:space-between; gap:12px; }
    .close { border:1px solid var(--rule); border-radius:5px; background:#faf9f1; min-width:38px; min-height:38px; font-size:22px; line-height:1; }
    .dialog-body { padding:18px 20px; }
    .dialog-body > * + * { margin-top:12px; }
    .dialog-body .item-list { padding:0; }
    .doc-meta { font-weight:650; }
    .slip-note { margin-top:12px; }
    @media (max-width:710px) {
        .page { width:min(100% - 24px,580px); margin-bottom:22px; }
        .top { min-height:50px; gap:8px; }
        .brand { gap:.4em; } .brand strong { font-size:19px; } .brand span { font-size:12px; padding-left:.55em; }
        .hero { min-height:100px; padding:13px 17px; } .hero::before { background:linear-gradient(90deg,rgba(252,249,235,.98),rgba(252,249,235,.82) 54%,rgba(250,249,229,.2)); }
        .hero-meta { font-size:12px; margin-top:6px; }
        .order-grid { display:flex; flex-direction:column; gap:10px; margin-top:9px; }
        .order-grid > * { width:100%; }
        .items-head { padding:12px 15px 8px; }
        .column-head { margin-inline:15px; }
        .item-list { padding-inline:15px; }
        .item { padding:7px 0; }
        .item-title { font-size:15px; }
        .actions { padding:3px 15px; } .notice { padding:6px 15px; }
        .ship { display:grid; grid-template-columns:minmax(0,1fr) 95px; gap:0 10px; padding:12px 15px; align-items:start; }
        .ship-art { height:54px; width:95px; grid-column:2; grid-row:1 / span 2; object-position:center; border:0; border-radius:5px; }
        .ship-body { display:contents; } h2 { font-size:23px; }
        .ship-body > * { grid-column:1 / -1; }
        .ship-body h2 { grid-column:1; grid-row:1; }
        .ship-status { grid-column:1; grid-row:2; margin:3px 0 0; } .ship-note { margin:5px 0; }
    }
    .rate-winners { margin-top:10px; border-top:1px solid var(--rule); padding-top:12px; }
    .rate-winners h3 { font:650 17px/1.25 var(--serif); color:var(--ink); }
    .winner-context,.winner-source,.winner-empty { font-size:12px; line-height:1.45; color:var(--muted); }
    .winner-context,.winner-empty { margin:3px 0; }
    .winner-list { margin:6px 0 3px; padding:0; list-style:none; }
    .winner-list li { display:grid; grid-template-columns:minmax(0,1fr) auto; align-items:baseline; gap:1px 8px; padding:6px 0; border-bottom:1px solid var(--rule); }
    .more-winners > summary { min-height:40px; padding:8px 0; color:var(--forest); font-size:13px; font-weight:650; }
    .winner-service { font-size:14px; font-weight:650; overflow-wrap:anywhere; }
    .winner-source { grid-column:1/-1; color:var(--forest); }
    .winner-price { color:var(--forest); font-size:15px; font-variant-numeric:tabular-nums; }
    .rate-winners [hidden] { display:none!important; }
    .postage { margin-top:13px; }
    .postage > summary { display:flex; align-items:center; justify-content:space-between; gap:10px; min-height:46px; padding:10px 15px; font-weight:650; }
    .postage > summary span:first-child::before { content:"▸"; padding-right:7px; }
    .postage[open] > summary span:first-child::before { content:"▾"; }
    .postage[open] > summary { border-bottom:1px solid var(--rule); }
    .rate-summary,.rate-context,.rate-help,.rate-sources,.postage-list small { font-size:13px; color:var(--muted); }
    .postage [hidden] { display:none !important; }
    .rate-body { padding:4px 16px 15px; }
    .rate-context { margin:10px 0; font-weight:600; }
    .postage-list { padding:0; list-style:none; }
    .postage-list li { display:grid; grid-template-columns:minmax(0,1fr) auto; align-items:center; gap:10px; padding:9px 0; border-bottom:1px solid var(--rule); }
    .postage-list small { display:block; } .rate-money { text-align:right; font-variant-numeric:tabular-nums; }
    .rate-help { margin:8px 0; line-height:1.45; } .rate-sources { display:flex; flex-wrap:wrap; gap:5px 17px; margin:10px 0 3px; }
    .quote-form { margin-top:14px; } .quote-form fieldset { min-width:0; border:0; padding:0; margin:4px 0 13px; }
    .quote-form legend { font-weight:650; margin:4px 0 7px; }.rate-fields { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; }
    .quote-form label { display:block; color:var(--muted); font-size:13px; font-weight:600; }.quote-form input,.quote-form select { display:block; margin-top:3px; width:100%; min-width:0; min-height:44px; border:1px solid #b7c3b3; border-radius:7px; background:#fffefa; color:var(--ink); padding:7px 9px; font:inherit; font-size:16px; }
    .quote-row { display:grid; grid-template-columns:2.2fr 1fr 1fr auto; gap:8px; align-items:end; margin-bottom:6px; }
    .rate-errors { color:#823d27; padding-left:16px; } .rate-provider { max-width:300px; }
    @media(max-width:610px){ .rate-fields,.quote-row { grid-template-columns:repeat(2,minmax(0,1fr)); }.quote-row label:first-child{grid-column:1/-1}.postage > summary{align-items:flex-start}.rate-summary{text-align:right}.remove-rate{justify-self:start} }
    @media(max-width:370px){ .rate-fields label:has(input[type=date]) { grid-column:1/-1; } }
    @media print { .postage{display:none!important;} }
    @media print {
        @page { margin:.5in; }
        body { margin:0; background:white; color:black; font-family:Arial,sans-serif; font-size:11pt; }
        .page { width:auto; margin:0; }
        .top,.hero-art,.hero::before,.ship,.actions,.support,.preview-foot,dialog,.line-count { display:none!important; }
        .hero,.panel { padding:0; min-height:0; color:#000; background:white; border:none; border-radius:0; }
        .hero-meta, .choices dt,.column-head,.notice,.item-meta { color:#222; }
        .order-grid { display:block; }
        .items-head,.item-list,.notice { padding-left:0; padding-right:0; } .column-head { margin:0; }
        .item { break-inside:avoid; } .qty { border:0; background:white; } .choices { border-color:#555; }
        body:has(dialog[open]) { overflow:visible; } dialog::backdrop { background:none!important; }
    }
</style>
