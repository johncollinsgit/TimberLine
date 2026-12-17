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
.event-desk summary::after{content:'+';font:500 22px/1 sans-serif}
.event-desk details[open]>summary::after{content:'−'}
.event-desk .button.compact{min-height:42px}
.event-desk [id]{scroll-margin-top:6rem}
@media(max-width:620px){
.event-desk .desk-links{grid-template-columns:repeat(2,minmax(0,1fr))}
.event-desk .desk-links a{padding:.7rem}
.event-desk .desk-tabs{gap:0 .8rem}
}
</style>
@endpush
