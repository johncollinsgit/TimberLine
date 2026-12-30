@php
    $arrival = $maker->status === 'pending' && in_array($activeTab, ['home','products','launch'], true)
        && !$errors->any() && !request()->hasAny(['detail','new','open','page','pack','return_to']);
    $broughtProducts = (int) session('shop_imported') === $maker->id;
    $filmKey = substr(hash_hmac('sha256', 'arrival|'.session('marketplace_identity').'|'.$maker->id, config('app.key')), 0, 24);
    // Only show the owner's work. Never invent orders, visitors or market bookings.
    $shelf = app(\App\Services\Marketplace\MakerShopPreview::class)->shelf($maker);
    $piece = $shelf->flatten(1)->first(fn ($item) => !empty($item->images[0]));
    $profile = app(\App\Services\Marketplace\MakerProfile::class);
    $bio = $profile->biography($maker);
    $firstPhoto = array_key_first($profile->photos($maker));
    $cover = $firstPhoto !== null ? route('marketplace.public.maker.photos.preview', [$maker->id, $firstPhoto])
        : $profile->coverImage($maker);
    $scenes = [
        ['travelers-rest', 'Market day', 'What if Saturday was just the beginning?'],
        ['wheel', 'At your table', 'They came for your work. They stayed for your story.'],
        ['anderson', 'Your next market', '“Where can I find you next?”'],
        ['greenville', 'Between Saturdays', 'It’s Tuesday. They’re back.'],
    ];
@endphp
<dialog class="maker-arrival" aria-label="Welcome to {{ $marketBrand::spoken() }}" tabindex="-1" data-maker-arrival="{{ $filmKey }}"
    @if($arrival) data-first-arrival @endif @if($broughtProducts) data-import-success @endif>
    <section class="ma-gate" data-arrival-gate hidden>
        <div>
            <h2>Your market is waiting.</h2>
            <div class="ma-choices">
                <button type="button" data-arrival-enter>
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 4.9a1.5 1.5 0 0 1 2.25-1.3l12 7.1a1.5 1.5 0 0 1 0 2.6l-12 7.1A1.5 1.5 0 0 1 6 19.1Z"/></svg>
                    Enter {{ $marketBrand::name() }}
                </button>
                @if($arrival && request()->query('setup') !== 'free' && \App\Services\Marketplace\MakerPlusAccess::verifiedSession(request()))
                    <a data-arrival-plus href="{{ route('marketplace.public.plus.workspace', $maker->id) }}">
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Explore Maker Plus
                    </a>
                @endif
            </div>
            <button type="button" data-gate-sound aria-pressed="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" aria-hidden="true">
                    <path d="M3 9h4l5-4v14l-5-4H3z"/>
                    <path class="ma-waves" d="M16 8q4 4 0 8m3-11q7 7 0 14"/>
                    <path class="ma-cross" d="m16 9 6 6m0-6-6 6"/>
                </svg>
                <span>Sound on</span>
            </button>
        </div>
    </section>
    <div class="ma-scenes">
        <section class="ma-title" data-scene aria-hidden="true">
            <div>
                @if($marketBrand::tent())
                    <span class="ma-booth" aria-hidden="true"><img data-opening-logo="/images/marketplace/tent/cream-motion.svg" alt=""></span>
                @else
                    <img class="ma-alt-logo" src="{{ $marketBrand::art('cream') }}.svg" alt="" loading="lazy">
                @endif
                <span class="ma-prelude">Welcome to</span>
                <h2>@if($marketBrand::tent())Markets <em>&amp;</em> Makers @else{{ $marketBrand::name() }}@endif</h2>
                <span class="ma-line">The Upstate’s always-open farmers market</span>
            </div>
        </section>
        @foreach($scenes as [$film, $title, $headline])
            <section data-scene data-film="{{ $film }}" aria-hidden="true">
                <video muted playsinline loop preload="none" aria-hidden="true" disablepictureinpicture></video>
                @if($loop->last && $piece)
                    <figure class="ma-piece" aria-hidden="true">
                        <img data-arrival-photo="{{ $piece->editorImages()[0] }}" referrerpolicy="no-referrer" alt="">
                        <figcaption>{{ $piece->title }}<small>{{ $maker->name }}</small></figcaption>
                    </figure>
                @endif
                <div>
                    <h2>{{ $headline }}</h2>
                </div>
            </section>
        @endforeach
        <section class="ma-door" data-scene data-film="banner-elk" aria-hidden="true">
            <video muted playsinline loop preload="none" aria-hidden="true" disablepictureinpicture></video>
            <div>
                <header class="ma-sign">
                    <div class="ma-engraving" aria-hidden="true">
                        <svg viewBox="0 0 160 31" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-width="1.4">
                            <path d="M1 29h158M10 29l30-16 12 5 14-7 14 10m-16 8 37-20 18 9 8-3 24 14M89 16l12 5 6-4 12 8M30 29l14-7 17 7"/>
                            <path d="M58 14a16 16 0 0 1 31 0M73 1v9M64 3l4 6M82 3l-3 6M53 6l5 4M93 5l-4 4M17 15v14m-6-11 6-9 6 9m-14 5 8-10 8 10M138 14v15m-6-12 6-10 6 10m-13 5 7-10 7 10"/>
                        </svg>
                    </div>
                    <h2 @class(['ma-long-name'=>mb_strlen($maker->name)>24])>{{ $maker->name }}</h2>
                    @if(filled($maker->city))<span>{{ $maker->city }}</span>@endif
                </header>
                <strong class="ma-welcome">Welcome, maker. You belong here.</strong>
            </div>
        </section>
        <section class="ma-shop" data-scene aria-hidden="true">
            <div>
                <h2>What shoppers will see</h2>
                <template data-arrival-preview>
                    <article>
                        @include('marketplace.partials.shop-preview-header')
                        @if(filled($bio['practice'] ?? $maker->story))
                            <p>{{ Str::limit($bio['practice'] ?? $maker->story, 126) }}</p>
                        @endif
                        @if($shelf->isNotEmpty())
                            <ul>
                                @foreach($shelf as $options)
                                    @php($item = $options->first())
                                    <li>
                                        @if($image = $item->editorImages()[0] ?? null)
                                            <img src="{{ $image }}" alt="" referrerpolicy="no-referrer">
                                        @endif
                                        <strong>{{ $item->title }}</strong>
                                        @if($options->min('price_cents'))
                                            <small>@if($options->min('price_cents') !== $options->max('price_cents'))From @endif${{ number_format($options->min('price_cents') / 100, 2) }}</small>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </article>
                </template>
            </div>
        </section>
        <section class="ma-create" data-scene aria-hidden="true">
            <div><h2>Let’s Create.</h2></div>
        </section>
    </div>
    <audio data-arrival-music="/audio/marketplace/between-saturdays-v1.mp3" preload="none"></audio>
    <div class="ma-top">
        <img class="ma-watermark" src="{{ $marketBrand::basket() ? $marketBrand::art('cream.svg') : '/images/marketplace/tent/cream.svg' }}"
            alt="" aria-hidden="true" width="356" height="120" loading="lazy" draggable="false">
        <button type="button" data-arrival-sound aria-label="Play music" title="Play music" aria-pressed="false">
            <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round">
                <path d="M3 9h4l5-4v14l-5-4H3z"/>
                <path class="ma-waves" d="M16 8q4 4 0 8m3-11q7 7 0 14"/>
                <path class="ma-cross" d="m16 9 6 6m0-6-6 6"/>
            </svg>
        </button>
        <button type="button" data-arrival-close>Skip intro</button>
    </div>
    <div class="ma-footer">
        <div class="ma-progress" aria-label="Welcome chapters">
            <button type="button" aria-label="Welcome" data-scene-go="intro"><i></i></button>
            @foreach([...$scenes, [null, 'Your sign'], [null, 'Shopper preview'], [null, 'Let’s Create']] as $scene)
                <button type="button" aria-label="{{ $scene[1] }}" data-scene-go="{{ $loop->index }}"><i></i></button>
            @endforeach
        </div>
        <button type="button" data-arrival-restart hidden>Replay</button>
        <button type="button" data-arrival-play>Pause</button>
        <button type="button" data-arrival-next>Next @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])</button>
    </div>
</dialog>
<button type="button" class="ma-stop" data-arrival-stop hidden aria-label="Stop welcome music" title="Stop welcome music">
    <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        <path d="M3 9h4l5-4v14l-5-4H3zm13-1q4 4 0 8m3-11q7 7 0 14"/>
    </svg>
</button>
