<aside class="stories-neighbors" aria-label="Meet the makers">
    @isset($communityCalendar)
        <a class="stream-find" href="{{ route('marketplace.public.community.people') }}">@include('marketplace.partials.icon', ['name'=>'search']) Find people</a>
    @endisset
    @if(!empty($communityCalendar) && $communityCalendar->isNotEmpty())
        <section class="stream-dates" aria-label="Upcoming markets">
            <div class="stream-section"><h2>Coming up</h2><a href="{{ route('marketplace.public.markets') }}">All markets</a></div>
            @foreach($communityCalendar as $event)
                @php($date = $event['market'])
                @php($start = $date->starts_at->copy()->timezone($date->timezone))
                <a class="stream-date" href="{{ route('marketplace.public.markets.show', $date->slug) }}">
                    <img alt="" src="{{ $event['cover']['src'] }}" width="250" height="124" loading="lazy">
                    <time datetime="{{ $start->toIso8601String() }}"><span>{{ $start->format('M') }}</span>{{ $start->format('j') }}</time>
                    <strong>{{ $date->name }}</strong>
                    <span>{{ $start->format('l · g:i a T') }}</span>
                </a>
                @if($event['friends']->isNotEmpty())
                    <div class="stream-going" data-friends-going>
                        @foreach($event['friends'] as $friend)
                            <a href="{{ route('marketplace.public.social.profile', ['person', $friend->identity_id]) }}">{{ $friend->public_name }}</a>{{ $loop->last ? '' : ' & ' }}
                        @endforeach
                        {{ $event['friends']->count() === 1 ? 'is' : 'are' }} going
                    </div>
                @endif
            @endforeach
        </section>
    @endif
    @isset($communityCalendar)
        <div hidden data-suggestions-slot></div>
        @if(isset($communityCircles) && $communityCircles->isNotEmpty())
            <section class="stream-circles">
                <div class="stream-section"><h2>Public Circles</h2><a href="{{ route('marketplace.public.social.hub') }}#circles">See all</a></div>
                @foreach($communityCircles as $circle)
                    <a class="stream-circle" href="{{ route('marketplace.public.social.circle', $circle->id) }}">
                        @include('marketplace.partials.maker-glyph', ['glyph'=>'audience'])
                        <strong>{{ $circle->name }}</strong><span>Visit</span>
                    </a>
                @endforeach
            </section>
        @endif
    @endisset
    @if(!$starting && $makers->isNotEmpty())
    <div class="board-heading">
        <h2>{{ $following ? 'Your makers' : 'Meet your makers' }}</h2>
        @if($following)
            <a class="button secondary compact" href="{{ route('marketplace.public.account') }}#following">Manage</a>
        @else
            <a href="{{ route('marketplace.public.makers') }}">All makers</a>
        @endif
    </div>
    @foreach($makers as $maker)
        <a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong>@if($maker->city)<small>{{ $maker->city }}</small>@endif</span></a>
    @endforeach
    @endif
    @if(!isset($communityCalendar) || $communityCalendar->isEmpty())
    <a class="stories-market-link" href="{{ route('marketplace.public.markets') }}"><img src="/images/marketplace/welcome/market.webp" width="500" height="300" alt="" loading="lazy"><strong>See you at the market.</strong><span>Find your next local stop</span></a>
    @endif
</aside>
