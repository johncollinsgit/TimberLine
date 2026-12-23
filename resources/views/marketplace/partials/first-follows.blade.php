<section class="start-follow" data-first-follow aria-labelledby="start-heading">
    <h2 id="start-heading">Find makers &amp; markets</h2>
    <form class="start-search" role="search" method="get" action="{{ route('marketplace.public.stories') }}">
        <input type="hidden" name="feed" value="following">
        <input type="hidden" name="find" value="1">
        <input type="search" name="near" maxlength="100" value="{{ $near }}" placeholder="City or name" aria-label="City, maker or market name">
        <button class="button secondary compact">Search</button>
    </form>
    <details class="start-town" data-local-town id="local-town"{{ ($errors->getBag('followingTown')->any() || $errors->nearby->any()) ? ' open' : '' }}>
        <summary>{{ $hasTown ? 'Change town' : 'Choose town' }}</summary>
        <p>Your town stays private.</p>
        <form method="post" action="{{ route('marketplace.public.stories.town') }}">
            @csrf
            <label class="sr-only" for="following-town">Town</label>
            <input id="following-town" name="town" autocomplete="address-level2" maxlength="100" placeholder="Town"
                     @if($errors->getBag('followingTown')->any() || $errors->nearby->any()) aria-invalid="true" aria-describedby="following-town-error" @endif
                   value="{{ $errors->getBag('followingTown')->any() && is_string(old('town')) ? old('town') : '' }}" required>
            <button class="button compact" name="action" value="save">Save town</button>
        </form>
        @error('town', 'followingTown')<p class="start-town-error" role="alert">{{ $message }}</p>@enderror
        @error('town', 'nearby')<p class="start-town-error" role="alert" id="following-town-error">{{ $message }}</p>@enderror
          @if($hasTown)
            <form method="post" action="{{ route('marketplace.public.stories.town') }}" class="start-town-clear">
                @csrf
                <button class="button secondary compact" name="action" value="clear">Clear saved town</button>
            </form>
        @endif
    </details>
    @if($near === '' && $hasTown && !$hasLocalMakers && $makers->isNotEmpty())
        <p class="start-town-fallback">No local makers to suggest yet.</p>
    @endif
    @forelse($makers as $maker)
        <div class="start-maker">
            <a href="{{ route('marketplace.public.maker', $maker->slug) }}">
                @include('marketplace.partials.craft-avatar')
                <span><strong>{{ $maker->name }}</strong>@if($maker->city)<small>@if($maker->new_nearby)New nearby · @endif{{ $maker->city }}</small>@endif</span>
            </a>
            @if($maker->already_followed)
                <span class="start-added">@include('marketplace.partials.icon', ['name' => 'check']) Following</span>
            @else
            <form data-clip-choice method="post" action="{{ route('marketplace.public.maker.follow', $maker->slug) }}">
                @csrf
                <input type="hidden" name="following" value="1">
                <input type="hidden" name="feed" value="following">
                <button class="button compact" aria-label="Follow {{ $maker->name }}" aria-pressed="false" data-on="Following" data-off="Follow">Follow</button>
                <small role="status"></small>
            </form>
            @endif
        </div>
    @empty
        @if($marketSuggestions->isEmpty())
            <p>{{ $near ? 'No matches. Try another city or name.' : 'No suggestions yet. Find a market to explore.' }}</p>
        @endif
    @endforelse
    @if($marketSuggestions->isNotEmpty())
        <div class="start-market-list" aria-labelledby="start-market-heading">
            <h3 id="start-market-heading">Upcoming markets</h3>
            @foreach($marketSuggestions as $suggestion)
                @php($date = $suggestion['date'])
                @php($cover = $suggestion['cover'])
                @php($start = $date->starts_at->copy()->timezone($date->timezone))
                <div class="start-maker start-market">
                    <a href="{{ route('marketplace.public.markets.show', $date->slug) }}">
                        <img class="craft-avatar" src="{{ $cover['src'] }}" alt="{{ $cover['alt'] ?? '' }}" width="52" height="52" loading="lazy">
                        <span><strong>{{ $date->name }}</strong>
                            <small><time datetime="{{ $start->toIso8601String() }}">{{ $start->format('D, M j') }} ·
                                <span class="start-market-time">{{ $start->format($start->minute ? 'g:i a T' : 'g a T') }}</span>
                            </time></small>
                        </span>
                    </a>
                    <form data-clip-choice data-market-choice method="post" action="{{ route('marketplace.public.markets.follow', $suggestion['key']) }}">
                        @csrf
                        <input type="hidden" name="date" value="{{ $date->id }}">
                        <input type="hidden" name="following" value="{{ $suggestion['following'] ? '0' : '1' }}">
                        <input type="hidden" name="feed" value="following">
                        <button class="button compact" aria-label="{{ $suggestion['following'] ? 'Unfollow' : 'Follow' }} {{ $suggestion['name'] }}"
                            aria-pressed="{{ $suggestion['following'] ? 'true' : 'false' }}" data-on="Following" data-off="Follow"
                            data-label-on="Unfollow {{ $suggestion['name'] }}" data-label-off="Follow {{ $suggestion['name'] }}">
                            <span data-choice-label>{{ $suggestion['following'] ? 'Following' : 'Follow' }}</span>
                        </button>
                        <small role="status"></small>
                    </form>
                </div>
                @if(!empty($cover['credit']))
                    <small class="start-market-credit">@include('marketplace.partials.event-credit')</small>
                @endif
            @endforeach
        </div>
    @endif
    <div class="start-next">
        @if($near !== '')
            <a class="button secondary compact" data-clear href="{{ route('marketplace.public.stories', ['feed' => 'following', 'find' => 1]) }}">Clear search</a>
        @elseif($posts->isEmpty())
            <a class="button secondary compact" data-explore href="{{ route('marketplace.public.markets') }}">Explore markets</a>
        @endif
        <a class="button compact" data-open-following @if($posts->isNotEmpty()) data-existing @elseif(!$marketSuggestions->contains('following', true)) hidden @endif href="{{ route('marketplace.public.stories', ['feed' => 'following']) }}">See posts</a>
    </div>
</section>
