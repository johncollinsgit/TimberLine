@push('head')
<style>
.vendor-desk .vd-totals{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.8rem;padding:clamp(.9rem,3vw,1.6rem);color:#fffdf2;background:#174637;border-radius:1rem}
.vd-totals dt{font-size:.88rem;color:#efe8c1}.vd-totals dd{font-weight:700;font-size:clamp(1.12rem,2.4vw,1.7rem);margin:0;font-variant-numeric:tabular-nums}
.vendor-desk .vd-add,.vendor-desk .vd-fields{display:grid;align-items:start;grid-template-columns:repeat(auto-fit,minmax(min(100%,21rem),1fr));gap:1rem}
.vendor-desk .vd-fields{grid-template-columns:repeat(auto-fit,minmax(min(100%,12rem),1fr));align-items:center}
.vendor-desk .form-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:.85rem;min-width:0;padding-top:.65rem}
.vendor-desk .form-grid>*{margin:0}.vendor-desk .form-grid>.button{justify-self:start}
.vendor-desk input:not([type=checkbox]),.vendor-desk select{display:block;width:100%;max-width:100%;border:1px solid #b9bbae;background:white;color:#23352e;font:inherit;font-size:1rem;min-height:2.8rem;padding:.55rem;border-radius:.6rem}
.vendor-desk .vd-search{display:flex;flex-wrap:wrap;align-items:center;gap:.6rem;padding-top:.5rem}
.vendor-desk .vd-search label{flex:1 1 12rem}.vendor-desk .vd-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
.vendor-desk .vd-help{font-size:.91rem;color:#4d6056;line-height:1.5}
.vendor-desk .vd-tag{border-radius:.45rem;padding:.28rem .55rem;background:#e8f1df;color:#244835;font-size:.88rem;font-weight:650}
.vendor-desk .vd-warn{color:#7f3c1e;background:#ffebd7}
.vendor-desk .vd-row{scroll-margin-top:6rem}.vendor-desk .vd-row:target{outline:2px solid #42725b}
.vendor-desk .vd-row details{border-top:1px solid #e5e0ce;padding:.25rem 0}
.vendor-desk .vd-row details[open]{padding-bottom:1rem}
.vendor-desk .vd-row h2{font-size:1.35rem;margin-bottom:.5rem}
.vendor-desk .vd-record{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.6rem}
.vendor-desk .vd-record strong{font-variant-numeric:tabular-nums}
.vendor-desk .vd-amount{font-size:clamp(1.55rem,3vw,2.1rem)}
.vendor-desk .vd-danger{color:#8a3326}
@media(max-width:640px){.vendor-desk .vd-totals{grid-template-columns:repeat(2,minmax(0,1fr))}.vendor-desk .paper{padding:1rem}.vendor-desk .vd-fields label{min-width:0}}
</style>
@endpush
