<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#fcfaf2">
<title>{{ $booth ? $label : ($organizer ? 'Invite an organizer' : 'Invite a maker') }} · {{ \App\Services\Marketplace\MarketplaceBrand::name() }}</title>
@unless($booth)@include('marketplace.partials.share-preview', ['audience' => $organizer ? 'market' : 'maker'])@endunless
@if(!$booth && !$label)
<meta name="apple-mobile-web-app-title" content="{{ $organizer ? 'Market QR' : 'Maker QR' }}">
<link rel="manifest" href="/images/marketplace/{{ $marketBrand::directory() }}{{ $organizer ? 'invite-market' : 'invite' }}.webmanifest">
@endif
<link rel="apple-touch-icon" href="/images/marketplace/{{ $marketBrand::directory() }}app-192.png">
<style>
*{box-sizing:border-box}body{margin:0;background:#fcfaf2;color:#183f31;text-align:center;font:16px/1.4 system-ui,sans-serif;min-height:100svh;display:grid;place-items:center;padding:calc(1.4rem + env(safe-area-inset-top)) 16px calc(2rem + env(safe-area-inset-bottom))}
body:before{content:'';position:fixed;inset:55% 0 0;background:linear-gradient(#fcfaf2,rgba(252,250,242,.86) 40%,rgba(252,250,242,.15)),url('/images/marketplace/welcome/blue-ridge.webp') center/cover;z-index:-1}
main{max-width:540px;width:100%}.brand{width:min(60vw,255px);height:auto}small{display:block;text-transform:uppercase;letter-spacing:.13em;color:#874722;font-weight:700;font-size:.73rem;margin:2.7vh auto 8px}
h1{font:normal clamp(28px,6.8vw,44px)/1.08 Georgia,serif;overflow-wrap:anywhere;margin:.25em auto .5em}
#big{display:block;border:0;background:transparent;margin:0 auto;padding:0;cursor:zoom-in}#code{display:block;border-radius:12px;box-shadow:0 0 0 1px #c2cfbd;width:min(85vw,44svh,390px);height:auto}
.actions{display:flex;gap:8px;justify-content:center;margin:8px 0}.actions>*{flex:1;min-width:0;overflow-wrap:anywhere}
button,a,summary{color:inherit;cursor:pointer}button,.actions a{background:#fffef8;border:1px solid #b7c8b7;border-radius:9px;padding:12px 10px;min-height:45px;font:600 15px system-ui;text-decoration:none}
#target{display:flex;align-items:center;justify-content:center;min-height:48px;padding:10px 14px;background:#203c2a;color:white;font-weight:650;border-radius:12px;text-decoration:none}
#target:hover{background:#2f543e}.tools{display:flex;gap:8px;align-items:flex-start}.switch,.helper{flex:1;min-width:0;background:#fffef8f5;border:1px solid #b7c8b7;border-radius:10px;font-size:14px}
.switch,summary{display:flex;align-items:center;justify-content:center;gap:8px;min-height:46px;line-height:1.3;padding:8px 4px;font-weight:600;text-decoration:none}
summary{list-style:none}summary::-webkit-details-marker{display:none}summary:after{content:'';width:9px;height:9px;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-2px) rotate(45deg)}
.helper[open] summary:after{transform:translateY(2px) rotate(225deg)}.tools:has([open]){flex-direction:column}.tools:has([open])>*{width:100%}
.sub{font:italic clamp(17px,4.3vw,21px)/1.3 Georgia,serif;margin:14px auto;text-wrap:balance}
.actions>*{padding-inline:5px;font-family:inherit}.actions button:hover,.helper:hover{border-color:#427055}
@media(max-height:700px){.brand{width:min(48vw,175px)}small{margin-top:8px}#code{width:min(76vw,38svh)}.sub{margin:10px auto}}
.helper[open]{padding:0 12px 12px;text-align:left}
select{font:inherit;padding:10px;max-width:100%;width:100%}#feedback{margin:0;color:#153d30;background:#fcfaf2;font-weight:bold}
body.large #big{position:fixed;inset:0;background:white;width:100%;height:100%;z-index:1;display:grid;place-items:center;cursor:zoom-out}body.large #code{width:min(98vw,96svh);box-shadow:none}
@media print{.actions,.tools,#feedback,#target{display:none}#code{width:5in}body:before{display:none}body{min-height:auto}}
</style>
</head>
<body><main>
<a href="{{ $memberHome?->homeLink ?? '/' }}" aria-label="{{ $marketBrand::name() }} home" data-member-home>
    @if($marketBrand::tent())
        @include('marketplace.partials.basket-wordmark', ['compactLogo' => true, 'logoClass' => 'brand'])
    @else
        <img class="brand" src="{{ ($basketPreview ?? false) ? $marketBrand::art('ink.svg') : '/images/marketplace/markets-makers-wordmark.png' }}" alt="{{ $marketBrand::name() }}">
    @endif
</a>
<small>{{ $booth ? 'Meet the maker' : ($organizer ? 'For market organizers' : ($label ?? 'For independent makers')) }}</small>
<h1>{{ $booth ? $label : ($organizer ? 'Plan your next market' : 'Show what you make') }}</h1>
<button id="big" aria-label="Enlarge or close QR code" aria-pressed="false"><img id="code" width="880" height="880" src="{{ $image }}" alt="QR code for {{ $url }}"></button>
<p class="sub">{{ $booth ? 'Scan to follow my work and find my next market.' : ($organizer ? 'Invite makers and assign booths.' : 'Open a shop and apply for a booth.') }}</p>
<a href="{{ $url }}" id="target">{{ $booth ? 'Visit my maker page' : ($organizer ? 'Set up a market' : 'Start my maker page') }}</a>
<div class="actions"><button id="share">Share link</button><button id="save">Save QR</button><button id="print">Print</button></div>
<p role="status" id="feedback"></p>
<div class="tools">
@unless($booth)<a class="switch" href="{{ $organizer ? '/invite' : '/invite/market' }}">{{ $organizer ? 'Maker QR' : 'Organizer QR' }}</a>@endunless
<details class="helper"><summary>{{ $booth ? 'Using your sign' : ($organizer ? 'How it works' : 'Pick a market') }}</summary>
@if($organizer)
<p>Organizers can try the demo or claim a market. We verify each claim before granting access.</p>
@elseif(!$booth)
<label>Where are you meeting makers?<select id="event"><option value="">Any market</option></select></label>
<p>This tracks where you met. Makers apply separately.</p>
<p>@if($label)Use Save QR to keep this market’s code in your photos.@else Save this invitation to your home screen to show the code offline.@endif Makers can scan to start their shop, browse or get the app.</p>
<a href="/makers">Show a maker profile</a> · <a href="/markets">Browse markets</a>
@else
<p>Print this sign for your booth or tap the code to fill your screen. Visitors can browse before joining.</p>
@endif
</details>
</div>
</main>
<script>
const byId = id => document.getElementById(id), url = byId('target').href, notify = text => byId('feedback').textContent=text;
byId('big').onclick=()=>byId('big').setAttribute('aria-pressed',String(document.body.classList.toggle('large')));
document.addEventListener('keydown', e=>{if(e.key==='Escape'&&document.body.classList.contains('large')) byId('big').click()});
byId('print').onclick=()=>window.print();
byId('share').onclick=async()=>{
    try {
        if(navigator.share) return await navigator.share({title:@js(\App\Services\Marketplace\MarketplaceBrand::name()),url});
        await navigator.clipboard.writeText(url);notify('Link copied');
    } catch(e) { if(e.name!=='AbortError') window.prompt('Copy the invitation link', url); }
};
byId('save').onclick=async()=>{
    const canvas=document.createElement('canvas');canvas.width=1000;canvas.height=1200;
    const c=canvas.getContext('2d');c.fillStyle='#fff';c.fillRect(0,0,1000,1200);
    c.fillStyle='#163f31';c.textAlign='center';c.font='bold 58px Georgia';c.fillText(@js(\App\Services\Marketplace\MarketplaceBrand::name()),500,108);
    c.drawImage(byId('code'),40,140,920,920);c.font='48px Georgia';c.fillText(document.querySelector('h1').textContent,500,1120,940);
    const blob=await new Promise(resolve=>canvas.toBlob(resolve));
    const files=[new File([blob],location.pathname==='/invite/market'?'invite-a-market.png':'maker-and-basket.png',{type:'image/png'})];
    if(navigator.canShare?.({files})){try {await navigator.share({files});return;}catch(e){if(e.name==='AbortError')return;}}
    const a=document.createElement('a');a.href=URL.createObjectURL(blob);a.download=files[0].name;a.click();setTimeout(()=>URL.revokeObjectURL(a.href),60000);
};
if (location.protocol==='https:'||location.hostname==='localhost'){
    if ('serviceWorker' in navigator) navigator.serviceWorker.register('/mm-worker.js').catch(()=>notify('Save this code for offline use.'));
    const select=byId('event');
    if(select){
        select.onchange=()=>location.assign(select.value?'/invite?market='+encodeURIComponent(select.value):'/invite');
        fetch('/invite/markets').then(r=>r.json()).then(rows=>{
            for(const row of rows)select.add(new Option(row.label,row.id));
            select.value=new URL(location.href).searchParams.get('market')||'';
        }).catch(()=>select.disabled=true);
    }
}
</script></body></html>
