@php
    $intro = trim(filled($bio['practice'] ?? null) ? $bio['practice'] : (string)$maker->story);
    $person = $people->first();
    $welcomeTitle = config('marketplace-makers.'.$maker->slug.'.welcome.profile')
        ?? ($person && $people->count()===1 ? 'Meet '.$person['name'] : 'Welcome to '.$maker->name);
    $clip = config('marketplace-makers.'.$maker->slug.'.welcome.clip');
    $family = $clip && isset($features[$clip]);
    $showroom = $maker->slug === \App\Services\Marketplace\StaveRise\Showroom::MAKER_SLUG;
    $welcomePhoto = $person['photo'] ?? config('marketplace-makers.'.$maker->slug.'.welcome_photo')
        ?? config('marketplace-makers.'.$maker->slug.'.story_image.src') ?? $portfolio->first()['src'] ?? $picturedProducts->first()?->images[0] ?? null;
    $hasGoods = $features || $listings->isNotEmpty() || $storeGoods->isNotEmpty() || $storeProducts->total() || !empty($everbranchCollection);
    [$destination,$action] = match(true) {
        $family => [route('marketplace.public.maker.feature',[$maker->slug,$clip]), 'Watch their story · '.$features[$clip]['duration']],
        ($useWindow ?? false) && $showroom => [null, null],
        $showroom => [route('marketplace.public.shop.stave-rise'), 'Explore the showroom'],
        $nextDate !== null => [$makerUrl.'?section=markets'.($visitor?'&visitor=1':''),'See upcoming markets'],
        ($useWindow ?? false) && $hasGoods => [null, null],
        $hasGoods => [$makerUrl.'?section=products'.($visitor?'&visitor=1':''),'Browse products'],
        $videos->isNotEmpty() => [route('marketplace.public.watch.show',$videos->first()->id),'Watch a video'],
        $posts->isNotEmpty() => ['#maker-posts','Latest posts'],
        default => [null,null],
    };
@endphp
<section class="maker-welcome" aria-labelledby="maker-welcome-title">
    @if($welcomePhoto && $welcomePhoto !== $cover)
        <img src="{{ $welcomePhoto }}" width="340" height="234" alt=""
            @if(!isset($person['photo']) && config('marketplace-makers.'.$maker->slug.'.welcome.align_top')) class="welcome-align-top" @endif>
    @endif
    <div>
        <h2 id="maker-welcome-title">{{ $welcomeTitle }}</h2>
        @if($intro !== '')<p>{{ Str::limit($intro,210,preserveWords:true) }}</p>@endif
        @if($destination)
            <a href="{{ $destination }}">
                @if($family)<svg width="17" height="17" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M4 2.7c0-.8.7-1.1 1.4-.7l8.1 5.2a.9.9 0 0 1 0 1.6L5.4 14c-.7.4-1.4.1-1.4-.7z"/></svg>@endif
                {{ $action }}
            </a>
        @endif
    </div>
</section>
@push('head')
<style>
.mm-profile .maker-welcome{display:flex;align-items:center;gap:clamp(20px,3vw,46px);padding:18px;margin-top:16px;background:#f1f2e9;border-radius:18px;color:#203f2f;overflow-wrap:anywhere}
.mm-profile .maker-welcome img{width:32%;height:clamp(164px,16vw,216px);object-fit:cover;object-position:center 40%;border-radius:12px;flex:none}
.mm-profile .maker-welcome img.welcome-align-top{object-position:center 18%}
.mm-profile .maker-welcome div{padding:6px clamp(4px,2vw,28px) 6px 0;max-width:68ch}
.mm-profile .maker-welcome h2{font:400 clamp(25px,2.4vw,34px)/1.15 Georgia,serif;margin:0;text-wrap:balance;letter-spacing:-.02em;color:#173b2b}
.mm-profile .maker-welcome p{font-size:16px;line-height:1.5;color:#314637;margin:9px 0 0}
.mm-profile .maker-welcome a{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:44px;padding:9px 18px;border-radius:32px;background:#214d37;color:white;text-decoration:none;font-size:15px;font-weight:600;margin-top:15px}
.mm-profile .maker-welcome a:hover{background:#123523}
@media(max-width:640px){
.mm-profile .maker-welcome{display:block;padding:15px;margin-top:12px}
.mm-profile .maker-welcome img{width:86px;height:86px;float:right;margin:0 0 6px 12px}
.mm-profile .maker-welcome div{padding:0}
.mm-profile .maker-welcome h2{font-size:23px}
.mm-profile .maker-welcome p{font-size:15px;line-height:1.45}
.mm-profile .maker-welcome a{width:100%;margin-top:12px}
}
</style>
@endpush
