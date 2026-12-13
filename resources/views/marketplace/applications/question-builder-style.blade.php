@push('head')
<style>
.mm-call .call-builder{min-inline-size:0;margin:0;padding:clamp(.85rem,2vw,1.4rem);border:1px solid #d9d5c7;border-radius:.85rem}
.mm-call .call-builder legend{padding-inline:.4rem;font-size:1.15rem;font-weight:700}
.mm-call .call-builder p{font-size:.92rem;line-height:1.5;margin:.25rem 0 .85rem;max-width:68ch}
.mm-call .call-presets{border-radius:.65rem;padding:1rem;background:#edf3e8;margin-bottom:1rem}
.mm-call .call-presets .inline-actions{gap:.5rem}
.mm-call .call-presets [data-count]{margin:.85rem 0 0;font-weight:600;font-size:.83rem}
.mm-call .call-builder button{min-height:44px;font-size:.88rem;line-height:1.4}
.mm-call .call-builder [data-suggest]{padding:.55rem .8rem;border-radius:.55rem;border:1px solid #a5b99f;color:#244836;background:#fffef9;font-weight:600}
.mm-call .call-builder [data-suggest]:hover{background:#244836;color:#fff}
.mm-call .call-builder [data-undo]{margin-inline:.35rem}
.mm-call .call-group{padding:0;border-color:#ded9c9}
.mm-call .call-group summary{padding:.9rem .25rem;font-size:1rem}
.mm-call .call-group summary span{color:#42654b;font-size:.82rem;font-weight:500;margin-inline-start:.5rem}
.mm-call .call-prompt{display:grid;grid-template-columns:minmax(0,1fr) minmax(9rem,auto);gap:.75rem 1.5rem;align-items:center;padding:.85rem;border-radius:.55rem;margin-bottom:.35rem}
.mm-call .call-prompt:has(option:checked:not([value="off"])){background:#edf3e8}
.mm-call .call-prompt label{font-size:.97rem;font-weight:650;cursor:pointer}
.mm-call .call-prompt small{display:block;line-height:1.55;color:#4c5c4d;margin-top:.2rem}
.mm-call .call-prompt em{font-size:.78rem;font-style:normal;color:#325a3f;font-weight:650;margin-inline-start:.25rem}
.mm-call .call-prompt select,.mm-call .call-custom input{font-size:1rem;min-height:44px;width:100%;background:white}
.mm-call .call-custom{padding-top:1.15rem;border-top:1px solid #ded9c9}
.mm-call .call-custom label{font-size:.9rem;gap:.35rem;margin-top:.85rem}
.mm-call .call-custom [data-add-question]{margin-top:.35rem}
@media(max-width:600px){
    .mm-call .call-prompt{grid-template-columns:minmax(0,1fr);gap:.45rem;padding:.8rem .5rem}
    .mm-call .call-presets .inline-actions{display:grid;grid-template-columns:1fr}
    .mm-call .call-presets{padding:.75rem}
}
</style>
@endpush
