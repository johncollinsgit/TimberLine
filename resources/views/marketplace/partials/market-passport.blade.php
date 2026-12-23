<section class="market-passport" id="market-passport" aria-labelledby="passport-title">
    <header>
        <div>
            <p>{{ $passport['public'] ? 'Community collection' : ($passport['visible'] ? 'Sharing earned stamps' : 'Only you can see this') }}</p>
            <h2 id="passport-title">Market Passport</h2>
        </div>
        @unless($passport['public'])
            <a href="{{ route('marketplace.public.social.hub') }}#preferences">{{ $passport['visible'] ? 'Manage sharing' : 'Choose what to share' }}</a>
        @endunless
    </header>
    <ul class="passport-stamps">
        @foreach($passport['stamps'] as $stamp)
            <li @class(['passport-stamp', 'stamp-'.$stamp['icon'], 'stamp-earned' => $stamp['earned']])>
                <span class="passport-imprint" aria-hidden="true">
                    <svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        @switch($stamp['icon'])
                            @case('pickup')
                                <path d="M12 27v23h40V27M6 24l8-14h36l8 14M8 50h48M6 24a6.5 6.5 0 0 0 13 0 6.5 6.5 0 0 0 13 0 6.5 6.5 0 0 0 13 0 6.5 6.5 0 0 0 13 0M19 24l4-14m9 14V10m13 14-4-14M21 49V38h22v11"/>
                                @break
                            @case('makers')
                                <path d="M21 11h22l-3 7c0 8 13 8 13 20 0 7-4 11-10 15H21C15 49 11 45 11 38c0-12 13-12 13-20zM24 18h16M12 36q20 10 40 0M13 42q19 9 38 0M18 53h28"/>
                                @break
                            @default
                                <path d="M11 24h42v28H11zM8 17h48v7H8zM28 17v35m8-35v35M32 17c-3-11-14-13-14-6 0 4 4 6 14 6s14-2 14-6c0-7-11-5-14 6z"/>
                        @endswitch
                    </svg>
                </span>
                <div>
                    <strong>{{ $stamp['title'] }}</strong>
                    @if($passport['public'])
                        <span>{{ $stamp['earned'] }}+ {{ $stamp['unit'] }}</span>
                    @else
                        <span>{{ $stamp['count'] }} {{ $stamp['count'] === 1 ? Str::singular($stamp['unit']) : $stamp['unit'] }}</span>
                        <progress value="{{ $stamp['count'] }}" max="{{ $stamp['next'] ?? $stamp['count'] }}" aria-label="{{ $stamp['title'] }} progress"></progress>
                        <a href="{{ route('marketplace.public.'.$stamp['route'], $stamp['route'] === 'account.favorites' ? ['view' => $stamp['icon'] === 'makers' ? 'makers' : 'saved'] : []) }}">
                            @if($stamp['next']){{ $stamp['earned'] ? 'Next stamp' : 'First stamp' }} at {{ $stamp['next'] }}
                            @else View collection @endif
                        </a>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
    @if(!$passport['public'] && config('marketplace.product_reviews'))
        <div id="review-stamps" class="passport-reviews">
            <h3>Review stamps</h3>
            <a href="{{ route('marketplace.public.reviews.index') }}">My reviews</a>
        </div>
    @endif
    @if($passport['makers']->isNotEmpty())
        <h3>Favorite makers</h3>
        <ul class="passport-makers">
            @foreach($passport['makers'] as $maker)
                <li><a href="{{ route('marketplace.public.maker', $maker->slug) }}">
                    @include('marketplace.partials.craft-avatar')<span>{{ $maker->name }}</span>
                </a></li>
            @endforeach
        </ul>
    @endif
    @unless($passport['public'])
        <div class="passport-actions">
            @if($passport['visible'])<a href="{{ route('marketplace.public.social.profile', ['person', $identity->id]) }}">View public profile</a>@endif
            <a href="{{ route('marketplace.public.markets') }}">Find a market</a>
            <a href="{{ route('marketplace.public.makers') }}">Choose favorite makers</a>
            <a href="{{ route('marketplace.public.shop') }}">Save a find</a>
        </div>
        <small>One pickup stamp per collected, paid order. Imported receipts and fully refunded orders don’t count.</small>
    @endunless
</section>
