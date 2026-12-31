@push('head')
<style>
.mm-profile .mf-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:clamp(8px,2vw,18px)}
.mf-grid article{display:flex;flex-direction:column;min-width:0;gap:10px}
.mm-profile .mf-grid a{display:flex;text-decoration:none;align-items:center;justify-content:center;font-weight:600;font-size:15px}
.mf-grid .mf-clip{position:relative;aspect-ratio:9/16;width:100%;border-radius:14px;overflow:hidden;background:#1f493a}
.mf-grid .mf-clip img{width:100%;height:100%;position:absolute;inset:0;object-fit:cover}
.mf-grid .mf-clip span{position:absolute;inset:auto 9px 10px auto;border-radius:18px;background:#16231ddb;color:white;display:flex;gap:5px;align-items:center;padding:4px 9px;font-size:13px}
.mm-profile .mf-grid .mf-item{flex:1;min-height:44px;text-align:center;text-wrap:balance;line-height:1.25;border-radius:14px;padding:7px;background:#e9efe5;color:#194331}
.mm-profile .mf-grid a:hover{box-shadow:0 0 0 2px #285441}
.mm-profile .mf-credit{font-size:13px;color:#46594c;margin:0 0 12px}
.mm-profile .mf-grid a.mf-more{display:block;align-self:start;line-height:1.3;color:#1c382a;font-size:15px;overflow-wrap:anywhere}
.mf-grid .mf-more img{display:block;width:100%;height:auto;aspect-ratio:1;object-fit:cover;border-radius:12px;margin-bottom:9px}
.mf-grid .mf-more small{display:block;font-size:14px;color:#505f54;font-weight:400;margin-top:4px}
.mm-profile .mf-more-items{margin-top:20px;row-gap:20px}
@media(max-width:580px){.mm-profile .mf-more-items{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:12px}}
@media(max-width:580px){.mm-profile .mf-grid a.mf-item{font-size:14px;padding-inline:3px}.mm-profile .mf-grid .mf-clip span{bottom:6px;right:6px;padding:3px 6px;font-size:12px}}
</style>
@endpush
@php
    $showClips = collect($features)->filter(fn ($item) => isset($item['duration']));
    $moreGoods = collect($features)->filter(fn ($item) => isset($item['photo']) && !$item['native']);
@endphp
@if($section !== 'products' && $showClips->isNotEmpty())
<p class="mf-credit">Clips by {{ \App\Services\Marketplace\MarketplaceBrand::name() }}</p>
<div class="mf-grid">
    @foreach($showClips as $key => $feature)
        <article>
            <a class="mf-clip" href="{{ route('marketplace.public.maker.feature', [$maker->slug, $key]) }}" aria-label="Play {{ $feature['title'] }}">
                <img src="{{ \App\Services\Marketplace\MakerFeatures::artwork($maker, $key.'.jpg') }}" alt="" width="270" height="480">
                <span><svg aria-hidden="true" viewBox="0 0 16 16" width="12" height="12" fill="currentColor"><path d="M3 1 15 8 3 15Z"/></svg>{{ $feature['duration'] }}</span>
            </a>
            <a class="mf-item" href="{{ $feature['url'] }}">{{ $feature['product'] }}</a>
        </article>
    @endforeach
</div>
@endif
@if($moreGoods->isNotEmpty() && ($section === 'products' || $showClips->isEmpty()))
    <div class="mf-grid mf-more-items">
        @foreach($moreGoods as $more)
            <a class="mf-more" href="{{ $more['url'] }}">
                <img src="{{ $more['photo'] }}" alt="" width="320" height="320" loading="lazy">
                {{ $more['product'] }}
                <small>@isset($more['catalog'])<b>&#36;{{ number_format($more['catalog']['price_cents']/100, 2) }}</b>@if(!empty($more['size'])) · @endif@endisset{{ $more['size'] ?? '' }}</small>
            </a>
        @endforeach
    </div>
@endif
