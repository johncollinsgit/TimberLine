@php
    $access = app(\App\Services\Marketplace\MakerPlusAccess::class)->planningActive($maker);
    $amount = \App\Services\Marketplace\PilotPolicy::current()['plus_cents'];
    $monthly = $amount ? '$'.number_format($amount / 100, $amount % 100 ? 2 : 0).'/month' : null;
@endphp
<style>
    .mh-guide{margin:18px 0 22px;display:grid;grid-template-columns:minmax(188px,26%) 1fr auto;align-items:center;gap:22px;border:1px solid #d4decf;border-radius:20px;background:#fcfaf1;overflow:hidden;color:#224936;padding-right:22px}
    .mh-guide .mg-view{position:relative;align-self:stretch;min-height:178px}
    .mh-guide .mg-view>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
    .mh-guide .mg-view>span{position:absolute;left:12px;bottom:12px;border-radius:9px;background:#fffdf4;color:#204535;font-size:13px;padding:6px 11px;font-weight:650}
    .mh-guide .mg-preview{padding:17px 0}
    .mh-guide .mg-preview small{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#61694c;font-weight:700}
    .mh-guide h2{font:normal clamp(25px,2.35vw,33px)/1.15 var(--display,Georgia,serif);letter-spacing:-.035em;margin:5px 0 4px;color:#183e30}
    .mh-guide .mg-location{font-size:14px;color:#586b5b}
    .mh-guide .mg-note{display:flex;gap:10px;align-items:center;margin:12px 0 0;font-size:14px;line-height:1.42;color:#2c4939}
    .mh-guide .mg-face{width:36px;height:36px;flex:none;background:#e0ecde url('/images/marketplace/tent/john-welcome.jpg') 0 30%/300% auto;border-radius:50%}
    .mh-guide .mg-open{display:grid;justify-items:center;gap:8px}
    .mh-guide .mg-open>a{display:flex;gap:7px;align-items:center;justify-content:center;min-height:46px;padding:0 17px;font-size:15px;color:white;background:#204939;font-weight:600;text-decoration:none;border-radius:12px}
    .mh-guide .mg-open small{font-size:13px;color:#576355}
    @media(max-width:1050px){.mh-guide{grid-template-columns:29% 1fr;gap:4px 16px}.mh-guide .mg-view{grid-row:span 2}.mh-guide .mg-open{justify-self:start;margin-bottom:14px;display:flex;flex-wrap:wrap}.mh-guide .mg-preview{padding-bottom:6px}}
    @media(max-width:660px){.mh-guide{padding:0 0 14px;grid-template-columns:1fr}.mh-guide .mg-view{min-height:124px}.mh-guide .mg-preview{padding:8px 15px}.mh-guide .mg-open{margin:0 15px;justify-self:stretch;justify-content:space-between}.mh-guide .mg-open>a{padding:0 12px;font-size:14px}}
</style>
<section id="event-directory" class="mh-guide" aria-label="Maker Plus event directory">
    <div class="mg-view">
        <img src="/images/marketplace/events/banner-elk-field.webp" alt="Market tents in Banner Elk" loading="lazy">
        <span>May 29–30, 2027</span>
    </div>
    <div class="mg-preview">
        <small>Maker Plus · Event directory</small>
        <h2>Art on the Greene</h2>
        <span class="mg-location">Banner Elk, NC · 2 days · $200 booth in 2026</span>
        <p class="mg-note"><span class="mg-face" aria-hidden="true"></span><span><strong>John</strong> · {{ $directorySample['note'] }}</span></p>
    </div>
    <div class="mg-open">
        @if($access)
            <a href="{{ route('marketplace.public.plus.directory', $maker->id) }}">Open directory @include('marketplace.partials.maker-glyph',['glyph'=>'next'])</a>
        @else
            <a href="{{ route('marketplace.public.plus.workspace', $maker->id) }}"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" fill="none" stroke-width="1.7"><rect x="4" y="10" width="16" height="12" rx="3"/><path d="M7 10V7a5 5 0 0 1 10 0v3M12 15v3"/></svg> Unlock directory</a>
            @if($monthly)<small>Maker Plus · {{ $monthly }}</small>@endif
        @endif
    </div>
</section>
