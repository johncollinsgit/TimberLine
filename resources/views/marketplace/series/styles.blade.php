@push('head')
<style>
.mm-series{--pine:#173d31;--rule:#d7dfd3;max-width:60rem;margin:auto;color:var(--pine);padding:16px 14px 7rem;overflow-wrap:anywhere}
.mm-series *{box-sizing:border-box;min-width:0}
.mm-series :is(h1,h2,p,form,ul){margin:0}
.mm-series h1{font-size:clamp(24px,3vw,32px);line-height:1.15}
.mm-series h2{font-size:21px;line-height:1.25}
.mm-series :is(small,p,li){font-size:14px;line-height:1.45;color:#4a6053}
.mm-series .series-line{display:flex;gap:8px;align-items:center;justify-content:space-between;flex-wrap:wrap}
.mm-series .series-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px;align-items:start;margin-top:14px}
.mm-series .series-stack,.mm-series .series-box,.mm-series form{display:grid;gap:12px}
.mm-series .series-box{padding:16px;border:1px solid var(--rule);border-radius:16px;background:#fffefa}
.mm-series label{display:grid;gap:6px;font-size:14px;color:var(--pine);font-weight:600;line-height:1.35}
.mm-series :is(input:not([type=checkbox]),select,textarea){display:block;font-weight:400;color:#1f2b23;background:white;border:1px solid #94a79a;border-radius:10px;padding:10px;width:100%;min-height:46px;font-family:inherit;font-size:16px;line-height:1.4}
.mm-series form label.series-check{display:flex;flex-flow:row nowrap;align-items:center;gap:10px;min-height:44px;font-weight:500;text-align:left}
.mm-series form .series-check input:is([type=checkbox],[type=radio]){flex:0 0 20px;width:20px;height:20px;min-height:20px;padding:0;margin:0;accent-color:var(--pine)}
.mm-series .series-choice{display:grid;gap:4px}
.mm-series .series-choice label{padding:8px;border:1px solid transparent;border-radius:10px;cursor:pointer}
.mm-series .series-choice label:has(:checked){background:#edf3ea;border-color:#b4c3b7}
.mm-series .series-choice:has(input[type=radio]:checked) textarea{display:none}
.mm-series .series-choice:has(input[value=custom]:checked) textarea{display:block}
.mm-series :is(button,.series-action){display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 14px;color:white;background:var(--pine);border:1px solid var(--pine);font:600 14px/1.35 system-ui;cursor:pointer;text-decoration:none;border-radius:10px;text-align:center}
.mm-series :is(button,.series-action){font-family:inherit}
.mm-series :is(.secondary,.series-action){color:var(--pine);background:#fff;border-color:#b4c3b7}
.mm-series :is(button,.series-action):focus-visible{outline:3px solid #b95926;outline-offset:2px}
.mm-series .series-list{display:grid;max-height:16rem;overflow:auto;gap:4px}
.mm-series .series-list>*+*,.mm-series .series-person{border-top:1px solid var(--rule);padding-top:8px}
.mm-series .series-tabs{display:flex;gap:4px;border-radius:14px;background:#e5ece3;padding:4px;margin-top:14px}
.mm-series .series-tabs a{flex:1;display:grid;place-content:center;border:none;border-radius:10px;background:transparent;padding:6px}
.mm-series .series-tabs [aria-current],.mm-series .series-options [aria-current]{background:var(--pine);color:#fff}
.mm-series .series-options{display:grid;gap:6px}
.mm-series .series-options a{justify-content:flex-start;text-align:left}
.mm-series .series-note{border-radius:10px;padding:10px;background:#edf3ea;white-space:pre-wrap}
.mm-series .series-settings{grid-template-columns:minmax(12rem,15rem) minmax(0,1fr)}
.mm-series .series-mobile{display:none}
.mm-series .series-person button{padding-inline:10px}
@media(max-width:710px){
.mm-series .series-grid{grid-template-columns:minmax(0,1fr)}
.mm-series .series-options{display:none}
.mm-series .series-mobile{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:8px}
.mm-series .series-mobile button{white-space:nowrap}
.mm-series .series-box{padding:13px}
}
</style>
@endpush
