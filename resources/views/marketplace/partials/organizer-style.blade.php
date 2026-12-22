@push('head')
<style>
.event-desk.page-shell{max-width:58rem;padding-block:1rem 2rem;overflow-wrap:anywhere}
.event-desk [hidden]{display:none!important}
.event-desk h1,.event-desk h2,.event-desk p{margin:0}
.event-desk h1{font-size:clamp(1.45rem,4vw,2rem)}
.event-desk h2{font-size:clamp(1.3rem,3vw,1.65rem)}
.event-desk p{font-size:.94rem;line-height:1.4;color:#485c50;margin-block:.28rem .75rem}
.event-desk .desk-line,.event-desk .desk-tabs{display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap}
.event-desk .desk-tabs{justify-content:start;gap:0 1rem;margin-block:.2rem}
.event-desk .desk-tabs a{display:flex;align-items:center;min-height:44px;text-decoration:none;color:#3e5849;font-size:.92rem;font-weight:600}
.event-desk .desk-tabs a[aria-current]{box-shadow:inset 0 -3px #1a4433;color:#163d2d}
.event-desk .desk-links{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.45rem}
.event-desk .desk-dates{display:flex;gap:.5rem;overflow:auto;scroll-snap-type:x proximity;padding-block:.3rem;margin-bottom:.5rem}
.event-desk :is(.desk-links,.desk-dates) a{display:flex;flex-direction:column;justify-content:center;gap:.1rem;color:#193d2e;background:#fff;border:1px solid #ced7cb;border-radius:.75rem;padding:.8rem .95rem;text-decoration:none;line-height:1.35}
.event-desk .desk-dates a{padding:.45rem .8rem;font-size:.9rem;max-width:15rem;flex-shrink:0;scroll-snap-align:start}
.event-desk .desk-dates span{overflow:hidden;white-space:nowrap;text-overflow:ellipsis}
.event-desk :is(.desk-links,.desk-dates) span{font-size:.85rem;opacity:.86}
.event-desk .desk-links a:nth-child(-n+2),.event-desk .desk-dates a[aria-current]{background:#1b4736;color:white;border-color:#1b4736}
.event-desk :is(.desk-links,.desk-dates) a:hover{box-shadow:inset 0 0 0 2px #b2965c}
.event-desk .desk-box{border-top:1px solid #ced7cb;padding:0 .1rem .15rem}
.event-desk summary{display:flex;align-items:center;justify-content:space-between;gap:10px;min-height:44px;list-style:none;font-weight:650;cursor:pointer;line-height:1.4;padding-block:.72rem}
.event-desk summary::-webkit-details-marker{display:none}
.event-desk summary::after{content:"";width:9px;height:9px;border:solid currentColor;border-width:0 2px 2px 0;transform:rotate(45deg);margin-right:6px}
.event-desk details[open]>summary::after{transform:rotate(225deg)}
.event-desk .button.compact{min-height:42px}
.event-desk .roster-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(115px,100%),1fr));gap:4px 8px;margin-top:8px;max-width:24rem}
.event-desk .roster-actions .button{min-height:44px;justify-content:center}
.event-desk .event-work{margin:12px 0;background:#fffefa;border:1px solid #dedbcf;border-radius:15px;padding:0 14px;min-width:0}
.event-desk .event-tabs{display:flex;flex-wrap:wrap;gap:2px;border-bottom:1px solid #e8e4d9;padding-block:3px}
.event-desk .event-tabs button{flex:1 0 auto;font:600 14px/1.15 var(--sans);border:0;color:#64645a;cursor:pointer;background:none;padding:0 5px;min-height:44px}
.event-desk .event-tabs button[aria-pressed=true]{color:#263e2c;box-shadow:inset 0 -3px currentColor}
.event-desk .event-work.ready .desk-box[open]{padding:12px 0;border-top:0}
.event-desk .event-work.ready .desk-box>summary{min-height:0;padding:0 0 8px;font-size:14px;cursor:default;pointer-events:none}
.event-desk .event-work.ready .desk-box>summary:after,.event-desk .roster-actions summary:after{display:none}
.event-desk .event-work.ready .desk-box>.roster-person{position:relative;border:0;margin:0;padding:4px 0}
.event-desk .event-work.ready .roster-person+.roster-person{border-top:1px solid #dedbcf;padding-top:12px;margin-top:8px}
.event-desk .roster-person strong{display:inline-block;max-width:calc(100% - 54px);vertical-align:middle}
.event-desk .roster-position{display:inline-block;vertical-align:middle;border-radius:8px;background:#eef2e9;padding:3px 8px;font-size:13px;margin-right:40px}
.event-desk .roster-person{position:relative}
.event-desk .roster-actions details{grid-column:1/-1}
.event-desk .roster-actions details summary{position:absolute;right:0;top:-4px;width:44px;height:44px;justify-content:center;color:#354735;border-radius:12px;padding:0}
.event-desk .roster-actions details[open] summary{background:#eeeae0}
.event-desk .roster-actions details[open]{padding:8px 12px;background:#fcf1e9;border-radius:12px}
.event-desk .roster-actions details:not([open]){height:0}
@media(max-width:360px){.event-desk .event-tabs button{font-size:13px;padding:0 3px}}
.event-desk [id]{scroll-margin-top:6rem}
@media(max-width:620px){
.event-desk .desk-links{grid-template-columns:repeat(2,minmax(0,1fr))}
.event-desk .desk-links a{padding:.7rem}
.event-desk .desk-tabs{gap:0 .8rem}
}
</style>
@endpush
