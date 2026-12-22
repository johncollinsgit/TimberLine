@push('head')
<style>
.mm-call .call-builder{min-inline-size:0;margin:0;padding:clamp(.85rem,2vw,1.4rem);border:1px solid #d9d5c7;border-radius:.85rem}
.mm-call .call-builder legend{padding-inline:.4rem;font-size:1.15rem;font-weight:700}
.mm-call .call-builder p{font-size:.92rem;line-height:1.5;margin:.25rem 0 .85rem;max-width:68ch}
.mm-call .call-presets{background:var(--mb-paper,#f7f5ec)}
.mm-call .call-presets .inline-actions{gap:.5rem;margin:0 .1rem .5rem}
.mm-call .call-presets [data-count]{margin:.45rem .7rem .6rem;font-weight:600;font-size:.83rem}
.mm-call .call-builder button{min-height:44px;font-size:.88rem;line-height:1.4}
.mm-call .call-builder [data-suggest]{padding:.55rem .8rem;border-radius:.55rem;border:1px solid #a5b99f;color:#244836;background:#fffef9;font-weight:600}
.mm-call .call-builder [data-suggest]:hover{background:#244836;color:#fff}
.mm-call .call-group{padding:0 .6rem;margin:0;border:1px solid var(--mb-line,#ded9c9);border-radius:0}
.mm-call .call-group:first-of-type{border-radius:.65rem .65rem 0 0}
.mm-call .call-group:last-of-type{border-radius:0 0 .65rem .65rem}
.mm-call .call-group+.call-group{border-top:0}
.mm-call .call-group summary{display:flex;align-items:center;justify-content:space-between;gap:10px;min-height:44px;padding:.5rem .15rem;font-size:.93rem;list-style:none}
.mm-call .call-group summary::-webkit-details-marker{display:none}
.mm-call .call-group summary::after{content:"";width:10px;height:10px;flex:none;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-2px) rotate(45deg);margin-inline:5px}
.mm-call .call-group[open]>summary::after{transform:translateY(2px) rotate(225deg)}
.mm-call .call-group summary small{color:#42654b;font-size:.8rem;font-weight:500;margin-inline-start:.35rem}
.mm-call .call-prompt{display:grid;grid-template-columns:minmax(0,1fr) minmax(9rem,auto);gap:.75rem 1.5rem;align-items:center;padding:.85rem;border-radius:.55rem;margin-bottom:.35rem}
.mm-call .call-prompt:has(option:checked:not([value="off"])){background:#edf3e8}
.mm-call .call-prompt label{font-size:.97rem;font-weight:650;cursor:pointer}
.mm-call .call-prompt small{display:block;line-height:1.55;color:#4c5c4d;margin-top:.2rem}
.mm-call .call-prompt em{font-size:.78rem;font-style:normal;color:#325a3f;font-weight:650;margin-inline-start:.25rem}
.mm-call .call-prompt select,.mm-call .call-custom input{font-size:1rem;min-height:44px;width:100%;background:white}
.mm-call .call-custom label{font-size:.93rem;gap:.25rem;margin-top:.85rem}
.mm-call .call-custom [data-add-question]{margin-top:.5rem}
.mm-call .call-actions{position:sticky;bottom:0;z-index:2;display:flex;align-items:center;justify-content:flex-end;gap:8px;padding:8px 0 max(8px,env(safe-area-inset-bottom));background:var(--mb-white,#fffef9);border-top:1px solid var(--mb-line,#ded9c9)}
.mm-call .call-actions .button,.mm-call .call-preview .button{min-height:44px;font-size:.92rem;line-height:1.25;text-align:center}
#call-question-preview{position:fixed;inset:50% auto auto 50%;transform:translate(-50%,-50%);margin:0;width:min(34rem,calc(100% - 24px));height:fit-content;max-height:min(40rem,calc(100dvh - 24px));overflow:auto;padding:1rem;border:1px solid var(--mb-line,#ded9c9);border-radius:14px;background:var(--mb-white,#fffef9);color:var(--mb-ink,#26392e)}
.mm-call .call-preview::backdrop{background:#182b24a1}
.mm-call .call-preview-head{display:flex;justify-content:space-between;align-items:center;gap:10px}
.mm-call .call-preview h2{font-size:1.25rem;margin:0}
.mm-call .call-preview :is(p,form){margin:.35rem 0}
.mm-call .call-preview ul{list-style:none;padding:0;margin:.7rem 0 0}
.mm-call .call-preview li{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;border-top:1px solid var(--mb-line,#ded9c9);padding:.6rem 0}
.mm-call .call-preview small{flex:none;padding:2px 8px;border-radius:8px;background:#edf3e8;font-weight:600}
@media(max-width:600px){
    .mm-call .call-prompt{grid-template-columns:minmax(0,1fr);gap:.45rem;padding:.8rem .5rem}
    .mm-call .call-presets .inline-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}
    .mm-call .call-actions .button{flex:1;padding-inline:6px}
    #call-question-preview{inset:auto 0 max(12px,env(safe-area-inset-bottom));transform:none;margin:0 auto}
}
</style>
@endpush
