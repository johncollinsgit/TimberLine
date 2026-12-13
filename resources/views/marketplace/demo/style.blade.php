<style>
.trade-sample { --fern:#204b3a; --mist:#edf2e9; --wheat:#fbefd4; --hair:#dce0d6; --umber:#774125; font:400 16px/1.5 var(--sans,system-ui,sans-serif); }
.trade-sample * { box-sizing:border-box; }
.trade-sample [hidden] { display:none!important; }
.trade-sample :is(h3,p,fieldset,figure) { margin:0; }
.trade-sample :is(h2,h3,p,small,strong) { overflow-wrap:anywhere; }
.trade-sample :is(h3,strong) { line-height:1.28; }
.trade-sample :is(button,summary,select) { cursor:pointer; touch-action:manipulation; }
.trade-sample button { font:600 .93rem/1.25 var(--sans,system-ui,sans-serif); color:inherit; background:none; text-transform:none; letter-spacing:0; margin:0; border:0; border-radius:8px; padding:0; min-height:44px; }
.trade-sample :is(a,button,input,select):focus-visible { outline:3px solid #99562c; outline-offset:3px; }
.trade-sample :is(button,select):disabled { cursor:default; opacity:.55; }
.trade-sample :is(.try-btn,.try-alt,.try-link) { display:inline-flex; align-items:center; gap:7px; justify-content:center; min-height:44px; padding:10px 16px; font-size:.92rem; font-weight:650; line-height:1.25; text-decoration:none; white-space:normal; }
.trade-sample .try-btn { border-radius:9px; background:var(--fern); color:white; }
.trade-sample .try-alt { border-radius:9px; background:white; color:var(--fern); border:1px solid #b6c5b9; }
.trade-sample .try-link { color:var(--fern); padding-inline:0; text-decoration:underline; text-underline-offset:3px; }
.trade-sample .try-alt[aria-pressed=true] { background:var(--mist); border-color:var(--fern); }
.trade-sample small,.trade-sample .try-sub { display:block; font-size:.86rem; color:#526254; font-weight:450; line-height:1.45; }
.try-banner,.try-footer,.try-row,.try-line,.try-switch { display:flex; align-items:center; gap:10px 16px; flex-wrap:wrap; justify-content:space-between; }
.try-banner { padding:8px 18px; background:var(--wheat); color:#583c20; border-radius:12px; gap:4px 16px; }
.try-banner>div { display:flex; align-items:baseline; gap:3px 12px; flex-wrap:wrap; font-size:.9rem; flex:1; min-width:0; }
.try-banner strong { font-size:.95rem; }
.try-switch { justify-content:flex-start; margin:12px 0; gap:3px; padding:4px; background:#e9eee5; border-radius:12px; width:fit-content; }
.try-switch button { flex:1 0 auto; padding:9px 18px; color:#425849; }
.try-switch [aria-pressed=true] { background:white; color:var(--fern); box-shadow:0 1px 4px #243b2621; }
.try-hero { position:relative; isolation:isolate; display:grid; grid-template-columns:auto minmax(0,1fr); align-items:center; gap:clamp(10px,2vw,20px); padding:clamp(84px,13vw,158px) clamp(12px,3vw,32px) clamp(15px,2vw,25px); }
.try-hero .mm-profile-cover { inset:0; }
.try-hero .mm-profile-cover::after { background:linear-gradient(transparent 12%,#10291763 48%,#081e12eb); }
.try-hero .mm-profile-avatar { width:clamp(54px,15vw,96px); height:auto; stroke:none; fill:initial; border:2px solid #fff; }
.trade-sample .try-hero h1 { font-size:clamp(24px,6vw,48px); text-wrap:balance; }
.try-hero .mm-profile-location { margin:5px 0 0; }
.try-details { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px 20px; padding:clamp(13px,2.5vw,24px) clamp(12px,3vw,32px) 13px; }
.try-details > :first-child { flex:1 1 26rem; min-width:0; max-width:60ch; }
.try-details p { color:var(--muted); line-height:1.4; }
.try-details strong + p { margin-top:5px; }
.try-actions { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); flex:1 1 18rem; max-width:23rem; gap:8px; }
.try-actions button { padding-inline:8px; }
.trade-sample .mm-profile-nav { border-top:1px solid var(--hair); }
.trade-sample .mm-profile-nav a { font-size:.93rem; }
.trade-sample :is(.mm-profile-panel,.try-footer,.try-cols,.try-desk) { margin-top:18px; }
.trade-sample .try-cols .mm-profile-panel { margin:0; }
.try-cols { display:grid; grid-template-columns:1fr 1fr; gap:18px; }
.try-line { justify-content:flex-start; gap:8px; }
.try-stack { display:grid; gap:14px; min-width:0; }
.try-row > *, .try-line > * { min-width:0; }
.try-row > .try-spread,.try-line > .try-spread { flex:1; }
.try-divider { padding:14px 0; border-bottom:1px solid var(--hair); }
.try-divider:last-child { border-bottom:0; padding-bottom:0; }
.try-shelf { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:20px; margin-top:12px; }
.try-shelf article { position:relative; }
.trade-sample .try-product { display:grid; width:100%; gap:7px; justify-items:start; text-align:left; }
.try-product strong { margin-top:6px; font:600 1.18rem/1.2 var(--market-display,Georgia,serif); }
.try-art { display:block; width:100%; height:auto; aspect-ratio:1; border-radius:12px; }
.try-product .try-art { transition:transform .24s ease; }
.trade-sample .try-heart,.trade-sample .try-close { border-radius:50%; background:white; display:grid; place-items:center; width:44px; flex:none; height:44px; font-size:23px; color:var(--fern); box-shadow:0 1px 4px #20302916; }
.trade-sample .try-heart { position:absolute; right:7px; top:7px; }
.trade-sample .try-heart[aria-pressed=true] { color:#ae482f; }
.try-heart[aria-pressed=true] svg { fill:currentColor; }
.try-date { display:grid; place-content:center; width:56px; height:64px; color:var(--fern); background:var(--mist); border-radius:8px; font-size:.82rem; font-weight:650; line-height:1; text-align:center; }
.try-date b { font:600 1.6rem/1.1 var(--market-display,serif); }
.try-story { align-items:flex-start; gap:14px; }
.try-story .try-art,.try-thumb { width:88px; height:88px; border-radius:9px; object-fit:cover; }
.try-story p { margin:.35rem 0; }
.trade-sample .try-badge { color:var(--fern); background:var(--mist); border-radius:24px; padding:5px 10px; font-size:.82rem; width:fit-content; }
.try-desk { padding:clamp(16px,3vw,30px); border-radius:14px; background:#214838; color:white; }
.trade-sample .try-desk :is(h1,h2) { color:white; }
.try-desk>p { margin:.5rem 0 1rem; color:#f2f3e8; }
.try-stats { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; border-top:1px solid #ffffff52; padding-top:1rem; margin-top:1rem; font-size:.88rem; }
.try-stats strong { display:block; font-size:clamp(1.3rem,3vw,2rem); }
.trade-sample :is(select,input[type=number],textarea) { border:1px solid #abbcaf; padding:9px; border-radius:8px; min-height:44px; font:inherit; background:white; color:var(--ink); min-width:0; width:100%; }
.trade-sample label { font-size:.95rem; color:inherit; display:grid; gap:5px; margin:0; text-transform:none; letter-spacing:0; }
.trade-sample .try-confirm { display:flex; align-items:start; gap:10px; font-weight:450; }
.trade-sample input[type=checkbox] { width:20px; height:20px; accent-color:var(--fern); min-height:0; margin:2px 0; flex:none; }
.trade-sample .try-stock { width:76px; }
.try-footer { margin-bottom:3rem; padding-top:8px; border-top:1px solid var(--hair); }
.try-modal { width:min(475px,calc(100vw - 24px)); padding:clamp(15px,3vw,24px); max-height:min(90dvh,850px); overflow:auto; margin:auto; background:#fffefa; color:#1b3629; border:none; border-radius:16px; overscroll-behavior:contain; }
.try-modal::backdrop { background:#101f1ac2; }
.trade-sample .try-close { position:absolute; top:9px; right:9px; z-index:2; border:1px solid var(--hair); }
.try-modal h2 { padding-right:28px; margin-bottom:8px; }
.try-modal .try-art { max-width:245px; margin:auto; }
.try-note { padding:12px 14px; border-radius:10px; background:var(--mist); font-size:.92rem; }
.try-toast:not(:empty) { position:fixed; bottom:calc(84px + env(safe-area-inset-bottom)); z-index:555; left:50%; transform:translateX(-50%); width:max-content; max-width:92vw; padding:12px 18px; background:#173d30; color:white; line-height:1.4; border-radius:11px; box-shadow:0 4px 20px #142d2136; }
@media(max-width:800px) {
    .try-actions { max-width:none; }
    .try-details > :first-child { flex-basis:100%; }
    .try-details p { font-size:.94rem; }
    .try-cols,.try-shelf { gap:13px; }
    .try-cols { grid-template-columns:minmax(0,1fr); }
    .try-shelf { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .trade-sample .mm-profile-nav { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:0; padding-inline:6px; }
    .trade-sample .mm-profile-nav a { justify-content:center; }
    .try-switch { width:100%; }
    .try-switch button { padding-inline:8px; flex:1 0 46%; }
    .try-banner { padding:10px 12px; }
    .trade-sample .try-banner .try-link { font-size:.86rem; }
    .try-product strong { font-size:1.05rem; }
    .try-story .try-art,.try-thumb { width:62px; height:62px; }
    .try-stats { font-size:.78rem; }
}
@media(hover:hover) and (prefers-reduced-motion:no-preference) {
    .try-product:hover .try-art { transform:translateY(-4px); }
    .trade-sample .try-btn:enabled:hover { background:#0f3428; }
    .trade-sample .try-alt:enabled:hover { border-color:var(--fern); }
}
</style>
