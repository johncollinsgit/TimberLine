<section class="stories-shoppers" aria-labelledby="meet-shoppers"
    @if($identity) data-friend-widget @endif @if($nearbyShoppers?->isNotEmpty()) data-nearby-shoppers @endif>
    @if($identity && $nearbyShoppers?->isNotEmpty() && !request()->routeIs('marketplace.public.community.people'))
        <div class="friend-heading">
            <h2 id="meet-shoppers">Suggested friends</h2>
            <a href="{{ route('marketplace.public.community.people', ($nearbyShoppers->first()->broaderDiscovery ?? false) ? ['area' => 'all'] : []) }}" aria-label="See all people">See all</a>
        </div>
    @else
        <h2 id="meet-shoppers">Suggested friends</h2>
    @endif
    @if($nearbyShoppers?->isNotEmpty())
        <div class="shopper-list">
            @foreach($nearbyShoppers as $profile)
                <div class="shopper-suggestion">
                    <a href="{{ route('marketplace.public.social.profile', ['person', $profile->identity_id]) }}">
                        @include('marketplace.social.circle-avatar', ['label' => $profile->public_name])
                        <span><strong>{{ $profile->public_name }}</strong>@if($profile->town)<small>{{ $profile->town }}</small>@endif</span>
                    </a>
                    @include('marketplace.partials.person-follow', ['selected' => false])
                </div>
            @endforeach
        </div>
    @else
        <img class="shopper-scene" src="/images/marketplace/films/anderson.webp" width="480" height="200" alt="" loading="lazy">
        @if($identity && $nearbyShoppers === null)
            @unless(request()->routeIs('marketplace.public.community.people'))
                <a class="friend-setup" href="{{ route('marketplace.public.social.hub') }}#preferences">Set up profile</a>
            @endunless
        @elseif($identity && !($noOtherProfiles ?? false))
            <a class="friend-setup" href="{{ route('marketplace.public.social.hub') }}#circles">
                @include('marketplace.partials.maker-glyph', ['glyph'=>'audience']) Find a Circle
            </a>
        @endif
    @endif
    @if($identity)
        @include('marketplace.social.friend-invite')
    @endif
</section>
