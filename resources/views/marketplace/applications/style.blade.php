@push('head')
<style>
.mm-call{max-width:70rem;margin-inline:auto;overflow-wrap:anywhere}
.mm-call .paper{background:#fffef9;border:1px solid #ded9c9;padding:clamp(1rem,3vw,2rem);border-radius:1rem;margin-block:1rem;color:#26392e}
.mm-call .paper>:first-child,.mm-call .paper h2,.mm-call .paper h3{margin-top:0}
.mm-call .paper>:last-child{margin-bottom:0}
.mm-call summary{cursor:pointer;padding:.45rem 0;font-weight:700}
.mm-call .call-note{border-left:3px solid #b55e32;padding:.5rem 1rem;white-space:pre-line;max-width:68ch}
.mm-call .call-booth{display:flex;align-items:center;gap:10px;padding:10px 12px;margin:8px 0 10px;border:1px solid #d2ddcf;border-radius:10px;background:#edf2e8;line-height:1.35;scroll-margin-top:6rem}
.mm-call .call-booth strong,.mm-call .call-booth small{display:block}
.mm-call .call-line{padding:1rem 0;border-top:1px solid #ded9c9}
.mm-call .call-options{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));gap:.8rem}
.mm-call .call-options label,.mm-call .check{display:flex;align-items:flex-start;gap:.7rem;cursor:pointer}
.mm-call .call-options label{padding:.9rem;border:1px solid #ddd8cc;border-radius:.65rem}
.mm-call .call-options label:has(input:checked){border-color:#306047;background:#edf4e8}
.mm-call input:is([type=radio],[type=checkbox]){accent-color:#235438;flex:0 0 auto;width:1.15rem;height:1.15rem;margin:.12rem 0}
.mm-call .samples{display:flex;flex-wrap:wrap;gap:.75rem;margin-block:1rem}
.mm-call .samples img{display:block;width:8rem;aspect-ratio:1;object-fit:cover;border-radius:.5rem}
.mm-call .samples label{position:relative;display:grid;gap:.35rem;max-width:9rem;min-height:44px;cursor:pointer}
.mm-call .samples input[type=checkbox]{position:absolute;top:.5rem;right:.5rem;width:20px;height:20px;min-height:0;margin:0;outline:3px solid #fffefa;border-radius:4px}
.mm-call .samples label:has(input:checked) img{outline:2px solid #235438;outline-offset:2px}
.mm-call .samples label:has(input:focus-visible){outline:2px solid #235438;outline-offset:4px;border-radius:.5rem}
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
.mm-call :is(#settings > summary,.review-entry > summary,.review-panel > summary)::after,
.mm-call .booking-estimate > summary::after,
.mm-call.call-response summary::after {content:'';width:10px;height:10px;flex:none;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-2px) rotate(45deg);margin:0 4px 0 1px}
.mm-call :is(#settings,.review-entry,.review-panel,.booking-estimate)[open]>summary::after,.mm-call.call-response details[open]>summary::after {transform:translateY(2px) rotate(225deg)}
.mm-call #settings > summary {justify-content:space-between}
.mm-call .review-queues {display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px;margin:0 0 12px}
.mm-call .review-queues a {display:flex;gap:5px;justify-content:center;align-items:center;text-align:center;
    min-height:44px;padding:5px 6px;border:1px solid #ded9c9;border-radius:9px;color:#29483a;background:#fbfaf5;font-size:14px;line-height:1.15;text-decoration:none}
.mm-call .review-queues a[aria-current=page] {background:#263f30;border-color:#263f30;color:#fffefa}
.mm-call .review-queues a span {font-variant-numeric:tabular-nums;font-weight:700}
.mm-call .review-body .next-application {margin-block:8px;min-height:44px}
.mm-call .review-filters {margin-bottom:12px}
.mm-call .review-filters > label:only-child {grid-column:1/-1}
.mm-call .review-filters input[type=search] {width:100%;max-width:none;min-width:0}
.mm-call .review-filters :is(input,select) {min-height:44px;font-size:16px}
@media(max-width:580px){.mm-call .review-filters.form-grid{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:8px}}
@media(max-width:430px){.mm-call .review-filters.form-grid{grid-template-columns:minmax(0,1fr);gap:6px}}
.mm-call .review-entry {border-top:1px solid #ded9c9}
.mm-call :is(#settings > summary,.review-entry > summary,.review-panel > summary) {display:flex;align-items:center;gap:10px;min-height:44px;list-style:none}
.mm-call :is(#settings > summary,.review-entry > summary,.review-panel > summary)::-webkit-details-marker {display:none}
.mm-call .review-entry > summary {padding-block:10px;font-size:15px}
.mm-call .review-entry > summary > span:first-child {flex:1;min-width:0}
.mm-call .review-entry summary small {display:block;color:#536655;font-weight:400}
.mm-call .review-state {border-radius:10px;background:#eeeee5;color:#3f5042;padding:4px 8px;font-size:12px;font-weight:600;text-align:center;max-width:9rem}
.mm-call .review-state:is([data-label=confirmed],[data-label=offered]) {background:#e3ecde;color:#244a35}
.mm-call .review-body {padding:0 0 12px;max-width:44rem}
.mm-call .review-body form {margin:0}
.mm-call .review-body :is(.button,select) {min-height:44px}
.mm-call .review-body :is(select,textarea) {font-size:16px;width:100%;margin:3px 0 8px}
.mm-call .review-body details.review-panel {margin:0;padding:0;border-block-end:1px solid #ded9c9}
.mm-call .review-panel > summary {justify-content:space-between;font-size:14px}
.mm-call .review-panel > :is(div,form) {padding-bottom:12px}
.mm-call .review-body :is(.review-feedback,.review-capacity,.review-error) {margin:.55rem 0;font-size:.9rem}
.mm-call .review-error {color:#8c3c2d}
.mm-call .review-feedback {white-space:pre-line}
.mm-call :is(.review-booth,.review-alternatives) {display:flex;align-items:center;flex-wrap:wrap;gap:8px}
.mm-call .review-booth {justify-content:space-between}
.mm-call #booths form {scroll-margin-top:6rem}
.mm-call .booth-heading,.mm-call .booth-controls {display:flex;align-items:center;justify-content:space-between;gap:8px 12px;flex-wrap:wrap}
.mm-call .booth-heading h2,.mm-call .booth-heading p {margin:0}
.mm-call .booth-heading p {font-size:.9rem;color:#536655}
.mm-call .booth-assignment {display:grid;grid-template-columns:minmax(0,1fr) minmax(0,19rem);gap:8px 12px;align-items:center;margin:0;padding:.7rem .65rem}
.mm-call .booth-assignment h3 {margin:0;font:650 1rem/1.35 var(--sans,system-ui,sans-serif)}
.mm-call #booths .booth-assignment:target {background:#f0f4e9;border-radius:10px;outline:2px solid #506b53;outline-offset:0}
.mm-call .booth-controls {flex-wrap:nowrap;grid-column:2;grid-row:1}
.mm-call .booth-controls select {flex:1;min-width:0;min-height:44px;font-size:16px;margin:0}
.mm-call #booths .button {min-height:44px;margin:0}
.mm-call .booth-return {grid-column:1/-1;justify-self:start}
.mm-call #booths .booth-feedback {grid-column:1/-1;margin:0;font-size:.92rem;color:#295537}
.mm-call #booths .booth-error {color:#8c3c2d}
.mm-call #booths .booth-reservations {margin-top:8px}
.mm-call .booking-estimate.paper {padding-block:.35rem}
.mm-call .booking-estimate > summary {display:flex;align-items:center;gap:10px;min-height:44px;list-style:none}
.mm-call .booking-estimate summary::-webkit-details-marker {display:none}
.mm-call .booking-estimate summary > span {flex:1}
.mm-call .booking-estimate p {margin:.25rem 0 .6rem}
.mm-call .booking-estimate .button {min-height:44px;margin:0 0 .65rem}
@media(max-width:580px){
    .mm-call .booth-assignment {grid-template-columns:minmax(0,1fr)}
    .mm-call .booth-controls {grid-column:1;grid-row:auto}
}
@media(max-width:480px){.mm-call .offer-space {width:100%}.mm-call .review-state {max-width:7rem}}
@media(max-width:360px){.mm-call .review-queues a {font-size:13px;padding-inline:4px}.mm-call .review-body .next-application {width:100%}}
.mm-call.call-response form.inline-actions {display:grid;grid-template-columns:1fr;gap:.25rem}
.mm-call.call-response form.inline-actions>button {width:100%;font-size:1rem}
.mm-call.call-response .paper {margin-block:.75rem}
html[data-basket-preview] .mb-apply{color:var(--mb-ink);font:400 1rem/1.45 var(--mb-sans)}
html[data-basket-preview] .mb-apply :is(h1,h2){font-family:var(--mb-display);font-weight:400;letter-spacing:0}
html[data-basket-preview] .mb-apply .paper{border-color:var(--mb-line);background:var(--mb-white);padding:clamp(.85rem,2vw,1.3rem);color:var(--mb-ink)}
html[data-basket-preview] .mb-apply .mb-terms{display:grid;gap:.3rem;padding:0;background:none;border:none}
html[data-basket-preview] .mb-apply .event-costs{display:flex;flex-wrap:wrap;align-items:center;gap:4px 14px}
html[data-basket-preview] .mb-apply .event-costs p{font:600 .88rem/1.35 var(--mb-sans);margin:0;color:var(--mb-olive)}
html[data-basket-preview] .mb-apply :is(.form-grid,.shop-details[open]){display:grid;grid-template-columns:minmax(0,1fr);gap:14px}
html[data-basket-preview] .mb-apply :is(.shop-details,.mb-application-alerts){min-width:0;padding:0 .9rem;background:var(--mb-paper);border:1px solid var(--mb-line);border-radius:12px}
html[data-basket-preview] .mb-apply .shop-details[open]{padding-bottom:14px}
html[data-basket-preview] .mb-apply .shop-details summary span{font-weight:400}
html[data-basket-preview] .mb-apply #maker-application :is(textarea,select,input:not([type=checkbox])){font:400 1rem/1.4 var(--mb-sans);min-height:44px;width:100%;border-color:var(--mb-line)}
html[data-basket-preview] .mb-apply #maker-application textarea{height:5rem;resize:vertical}
html[data-basket-preview] .mb-apply .mb-application-alerts{display:grid;gap:4px;margin:0;padding:.35rem .8rem .8rem}
html[data-basket-preview] .mb-apply .mb-application-alerts legend{font-weight:700;padding-inline:.25em}
html[data-basket-preview] .mb-apply .mb-application-alerts div{display:flex;flex-wrap:wrap;align-items:center;gap:6px 20px}
html[data-basket-preview] .mb-apply .mb-application-alerts .check{min-height:44px;align-items:center;font:600 .94rem/1.35 var(--mb-sans);padding:0}
html[data-basket-preview] .mb-apply .mb-application-alerts .check input{min-height:0;accent-color:var(--mb-olive)}
html[data-basket-preview] .mb-apply .mb-application-alerts small{font:400 .84rem/1.4 var(--mb-sans)}
html[data-basket-preview] .mb-apply .mb-alert-form{display:grid;gap:10px;margin-block:14px}
html[data-basket-preview] .mb-apply .full.inline-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(8rem,100%),1fr));align-items:center;gap:8px;margin:0}
html[data-basket-preview] .mb-apply .full.inline-actions .button{padding-inline:.45rem;min-height:48px;height:100%}
html[data-basket-preview] .mb-apply .full.check{font:400 .88rem/1.38 var(--mb-sans);align-items:flex-start;margin:0}
html[data-basket-preview] .mb-apply .button{font:600 .95rem/1.3 var(--mb-sans);min-height:44px;white-space:normal}
</style>
@endpush
