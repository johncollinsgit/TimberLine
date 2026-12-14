@php($makerPage = route('marketplace.public.maker', $maker->slug))
@if($film)
    <article class="welcome-pick" data-welcome-post="post-video-{{ $film->id }}">
        <a href="{{ route('marketplace.public.watch.show', $film->id) }}">
            <div class="pick-photo pick-watch">
                <img src="{{ $profile['cover_image'] ?? route('marketplace.public.watch.poster', $film->id) }}" alt="" width="440" height="440">
                <span><svg aria-hidden="true" viewBox="0 0 24 24" width="14" height="14" fill="currentColor"><path d="M6 3v18l15-9z"/></svg> Watch</span>
            </div>
            <div class="pick-credit">
                @include('marketplace.partials.craft-avatar')
                <h3>{{ $film->title }}</h3>
                <span class="pick-by">{{ $maker->name }}</span>
            </div>
        </a>
    </article>
@endif
@if($market)
    <article class="welcome-pick">@include('marketplace.partials.market-square')</article>
@endif
@if($good)
    <article class="welcome-pick">
        <a href="{{ route('marketplace.public.shop.good', [$maker->slug, $good['slug']]) }}">
            <div class="pick-photo">
                <img src="{{ $good['photo_url'] }}" alt="" width="440" height="440" loading="lazy">
                <span class="pick-bag">@include('marketplace.partials.icon', ['name'=>'bag'])</span>
            </div>
            <div class="pick-credit">
                @include('marketplace.partials.craft-avatar')
                <h3>{{ $good['title'] }}</h3>
                <strong>{{ !empty($good['price_is_from']) ? 'From ' : '' }}&#36;{{ number_format($good['price_cents']/100, 2) }}</strong>
            </div>
        </a>
    </article>
@endif
@if(isset($profile['story_image']['src']))
    <article class="welcome-pick">
        <a href="{{ $makerPage }}">
            <div class="pick-photo"><img src="{{ $profile['story_image']['src'] }}" alt="" width="440" height="440" loading="lazy"></div>
            <h3>{{ $profile['welcome']['profile'] }}</h3>
            <span class="pick-by">{{ $maker->name }}@if($maker->city) · {{ $maker->city }}@endif</span>
        </a>
    </article>
@endif
