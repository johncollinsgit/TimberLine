<section class="start-follow" data-first-follow aria-labelledby="start-heading">
    <h2 id="start-heading">Find makers</h2>
    <form class="start-search" role="search" method="get" action="{{ route('marketplace.public.stories') }}">
        <input type="hidden" name="feed" value="following">
        <input type="hidden" name="find" value="1">
        <input type="search" name="near" maxlength="100" value="{{ $near }}" placeholder="City or maker" aria-label="City or maker name">
        <button class="button secondary compact">Search</button>
    </form>
    <details class="start-town" @if($errors->nearby->any()) open @endif>
        <summary>Set your town</summary>
        <form method="post" action="{{ route('marketplace.public.account.profile.town') }}">
            @csrf
            <label class="sr-only" for="following-town">Your town or city</label>
            <input id="following-town" name="town" autocomplete="address-level2" required maxlength="100" placeholder="Your town or city"
                @error('town', 'nearby') aria-invalid="true" aria-describedby="following-town-error" @enderror>
            <button class="button secondary compact">Save town</button>
        </form>
        @error('town', 'nearby')<p class="start-town-error" role="alert" id="following-town-error">{{ $message }}</p>@enderror
    </details>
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
        <p>{{ $near ? 'No matches. Try another city or name.' : 'No suggestions yet. Find a market to explore.' }}</p>
    @endforelse
    <div class="start-next">
        @if($near !== '')
            <a class="button secondary compact" data-clear href="{{ route('marketplace.public.stories', ['feed' => 'following', 'find' => 1]) }}">Clear search</a>
        @elseif($posts->isEmpty())
            <a class="button secondary compact" data-explore href="{{ route('marketplace.public.markets') }}">Explore markets</a>
        @endif
        <a class="button compact" data-open-following @if($posts->isNotEmpty()) data-existing @else hidden @endif href="{{ route('marketplace.public.stories', ['feed' => 'following']) }}">See posts</a>
    </div>
</section>
