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
<link rel="manifest" href="/images/marketplace/{{ ($basketPreview ?? false) ? 'basket/' : '' }}{{ $organizer ? 'invite-market' : 'invite' }}.webmanifest">
@endif
<link rel="apple-touch-icon" href="/images/marketplace/{{ ($basketPreview ?? false) ? 'basket/' : '' }}app-192.png">
<style>
*{box-sizing:border-box}body{margin:0;background:#fcfaf2;color:#183f31;text-align:center;font:16px/1.4 system-ui,sans-serif;min-height:100svh;display:grid;place-items:center;padding:calc(1.4rem + env(safe-area-inset-top)) 16px calc(2rem + env(safe-area-inset-bottom))}
body:before{content:'';position:fixed;inset:55% 0 0;background:linear-gradient(#fcfaf2,rgba(252,250,242,.86) 40%,rgba(252,250,242,.15)),url('/images/marketplace/welcome/blue-ridge.webp') center/cover;z-index:-1}
main{max-width:540px;width:100%}.brand{width:min(60vw,255px);height:auto}small{display:block;text-transform:uppercase;letter-spacing:.13em;color:#874722;font-weight:700;font-size:.73rem;margin:2.7vh auto 8px}
h1{font:normal clamp(28px,6.8vw,44px)/1.08 Georgia,serif;overflow-wrap:anywhere;margin:.25em auto .5em}
#big{display:block;border:0;background:transparent;margin:0 auto;padding:0;cursor:zoom-in}#code{display:block;border-radius:12px;box-shadow:0 0 0 1px #c2cfbd;width:min(85vw,44svh,390px);height:auto}
.actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:center;margin:12px 0}.actions>*{flex:1;min-width:95px}
button,a,summary{color:inherit;cursor:pointer}button,.actions a{background:#fffef8;border:1px solid #b7c8b7;border-radius:9px;padding:12px 10px;min-height:45px;font:600 15px system-ui;text-decoration:none}
#share{color:white;background:#173f31;border-color:#173f31}.sub{font:italic clamp(18px,4.3vw,23px)/1.3 Georgia,serif;margin:16px auto}.helper{background:#fcfaf2ed;padding:10px;border-radius:8px;font-size:14px;text-align:left}
summary{text-align:center;font-weight:600;min-height:28px;line-height:28px}select{font:inherit;padding:10px;max-width:100%;width:100%}#feedback{margin:0;color:#153d30;background:#fcfaf2;font-weight:bold}
body.large #big{position:fixed;inset:0;background:white;width:100%;height:100%;z-index:1;display:grid;place-items:center;cursor:zoom-out}body.large #code{width:min(98vw,96svh);box-shadow:none}
@media print{.actions,.helper,#feedback,.switch{display:none}#code{width:5in}body:before{display:none}body{min-height:auto}}
</style>
</head>
<body><main>
<a href="/" aria-label="{{ \App\Services\Marketplace\MarketplaceBrand::name() }} home"><img class="brand" src="{{ ($basketPreview ?? false) ? '/images/marketplace/basket/ink.svg' : '/images/marketplace/markets-makers-wordmark.png' }}" alt="{{ \App\Services\Marketplace\MarketplaceBrand::name() }}"></a>
<small>{{ $booth ? 'Meet the maker' : ($organizer ? 'For market organizers' : ($label ?? 'For independent makers')) }}</small>
<h1>{{ $booth ? $label : ($organizer ? 'Plan your next market' : 'Scan to explore the app') }}</h1>
<button id="big" aria-label="Enlarge or close QR code" aria-pressed="false"><img id="code" width="880" height="880" src="{{ $image }}" alt="QR code for {{ $url }}"></button>
<p class="sub">{{ $booth ? 'Scan to follow my work and find my next market.' : ($organizer ? 'Manage booth spaces, fees and paperwork.' : 'Add it to your home screen or look around first.') }}</p>
<a href="{{ $url }}" id="target">{{ $booth ? 'Visit my maker page' : ($organizer ? 'Explore the market demo' : 'Open '.\App\Services\Marketplace\MarketplaceBrand::name()) }}</a>
@unless($booth)<p class="switch"><a href="{{ $organizer ? '/invite' : '/invite/market' }}">{{ $organizer ? 'Show the maker QR instead' : 'Show the organizer QR instead' }}</a></p>@endunless
<div class="actions"><button id="share">Share link</button><button id="save">Save QR</button><button id="print">Print</button></div>
<p role="status" id="feedback"></p>
<details class="helper"><summary>{{ $booth ? 'How to use your sign' : ($organizer ? 'Save the organizer code' : 'Choose a market or save this code') }}</summary>
@if($organizer)
<p>Add this invitation to your home screen to keep the code handy. Scan it to try the market demo or request access. The {{ \App\Services\Marketplace\MarketplaceBrand::name() }} owner reviews each claim.</p>
@elseif(!$booth)
<label>Where are you meeting makers?<select id="event"><option value="">Any market</option></select></label>
<p>Choosing a market only records where the invitation started. Makers apply for events separately.</p>
<p>@if($label)Use Save QR to keep this market’s code in your photos.@else Save this invitation to your home screen to show the code offline.@endif Makers can scan it to explore the app, install it or join for free. They’ll need a connection.</p>
<a href="/makers">Show a maker profile</a> · <a href="/markets">Browse markets</a>
@else
<p>Print this sign for your booth or tap the code to fill your screen. Visitors can browse before joining.</p>
@endif
</details>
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
    const files=[new File([blob],location.pathname==='/invite/market'?'invite-a-market.png':'markets-and-makers.png',{type:'image/png'})];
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
