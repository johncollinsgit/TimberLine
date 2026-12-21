@push('head')
<style>
.mm-call{max-width:70rem;margin-inline:auto;overflow-wrap:anywhere}
.mm-call .paper{background:#fffef9;border:1px solid #ded9c9;padding:clamp(1rem,3vw,2rem);border-radius:1rem;margin-block:1rem;color:#26392e}
.mm-call .paper>:first-child,.mm-call .paper h2,.mm-call .paper h3{margin-top:0}
.mm-call .paper>:last-child{margin-bottom:0}
.mm-call summary{cursor:pointer;padding:.45rem 0;font-weight:700}
.mm-call .call-note{border-left:3px solid #b55e32;padding:.5rem 1rem;white-space:pre-line;max-width:68ch}
.mm-call .call-line{padding:1rem 0;border-top:1px solid #ded9c9}
.mm-call .call-options{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));gap:.8rem}
.mm-call .call-options label,.mm-call .check{display:flex;align-items:flex-start;gap:.7rem;cursor:pointer}
.mm-call .call-options label{padding:.9rem;border:1px solid #ddd8cc;border-radius:.65rem}
.mm-call .call-options label:has(input:checked){border-color:#306047;background:#edf4e8}
.mm-call input:is([type=radio],[type=checkbox]){accent-color:#235438;flex:0 0 auto;width:1.15rem;height:1.15rem;margin:.12rem 0}
.mm-call .samples{display:flex;flex-wrap:wrap;gap:.75rem;margin-block:1rem}
.mm-call .samples img{display:block;width:8rem;aspect-ratio:1;object-fit:cover;border-radius:.5rem}
.mm-call .samples label{max-width:9rem;cursor:pointer}
.mm-call .samples input:checked+img{outline:3px solid #235438;outline-offset:2px}
.mm-call .floor{overflow:auto;padding:.45rem;background:#f5f2e9;border-radius:.65rem;margin-block:1rem}
.mm-call .floor-grid{display:grid;grid-template-columns:repeat(var(--cols),minmax(5.5rem,1fr));gap:.5rem}
.mm-call .floor-grid button{min-height:4.5rem;border-radius:.4rem;padding:.45rem;background:#fffef9;color:#254b34;border:1px dashed #6e836e;cursor:pointer;line-height:1.2}
.mm-call .floor-grid button:disabled{opacity:1;cursor:default;background:#264f39;border:1px solid #264f39;color:white}
.mm-call .floor-grid button[aria-pressed=true]{background:#f5ca91;border:1px solid #6b4324}
.mm-call .floor-grid small{display:block;font-size:.8rem;margin-top:.25rem}
.mm-call details,.mm-call section{scroll-margin-top:6rem}
.mm-call [hidden]{display:none!important}
@media(prefers-reduced-motion:no-preference){
.mm-call .floor-grid button,.mm-call .call-options label{transition:background-color .16s ease,transform .16s ease}
.mm-call .floor-grid button:enabled:hover{transform:translateY(-2px);background:#f8dec0}
}
 .mm-call.call-response {max-width:45rem;padding-block:1rem}
.mm-call.call-response :is(h1,h2) {font-size:clamp(1.32rem,4vw,1.8rem);letter-spacing:-.02em;line-height:1.18;margin-block:.75rem .4rem}
.mm-call.call-response h2 {font-size:clamp(1.2rem,3vw,1.55rem);margin-top:0}
.mm-call.call-response :is(p,.inline-actions) {margin-block:.6rem;line-height:1.4}
.mm-call.call-response .call-note {padding:.25rem .65rem}
.mm-call.call-response .button {min-height:44px;border-radius:.6rem}
.mm-call.call-response :is(details,summary) {min-width:0}
.mm-call.call-response summary {min-height:44px;display:flex;align-items:center;gap:.5rem;justify-content:space-between;list-style:none}
.mm-call.call-response summary::-webkit-details-marker {display:none}
.mm-call.call-response summary::after {content:'+';font:600 1.25rem var(--sans)}
.mm-call.call-response details[open]>summary::after {content:'−'}
.mm-call.call-response form.inline-actions {display:grid;grid-template-columns:1fr;gap:.25rem}
.mm-call.call-response form.inline-actions>button {width:100%;font-size:1rem}
.mm-call.call-response .paper {margin-block:.75rem}
</style>
@endpush
