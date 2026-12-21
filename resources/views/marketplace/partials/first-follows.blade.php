<section class="start-follow" data-first-follow aria-labelledby="start-heading">
    <h2 id="start-heading">Who would you like to follow?</h2>
    <form class="start-search" role="search" method="get" action="{{ route('marketplace.public.stories') }}">
        <input type="hidden" name="feed" value="following">
        <input type="search" name="near" maxlength="100" value="{{ $near }}" placeholder="City or maker name" aria-label="City or maker name">
        <button class="button secondary compact">Find</button>
    </form>
    @forelse($makers as $maker)
        <div class="start-maker">
            <a href="{{ route('marketplace.public.maker', $maker->slug) }}">
                @include('marketplace.partials.craft-avatar')
                <span><strong>{{ $maker->name }}</strong>@if($maker->city)<small>@if($maker->new_nearby)New nearby · @endif{{ $maker->city }}</small>@endif</span>
            </a>
            <form method="post" action="{{ route('marketplace.public.maker.follow', $maker->slug) }}">
                @csrf
                <input type="hidden" name="following" value="1">
                <input type="hidden" name="feed" value="following">
                <button class="button compact" aria-label="Follow {{ $maker->name }}">Follow</button>
            </form>
        </div>
    @empty
        <p>{{ $near ? 'No matches. Try another city or name.' : 'No suggestions yet. Find a market to explore.' }}</p>
    @endforelse
    @if($near !== '')
        <a class="button secondary compact" data-clear href="{{ route('marketplace.public.stories', ['feed' => 'following']) }}">Clear search</a>
    @else
        <a class="button secondary compact" href="{{ route('marketplace.public.markets') }}">Explore markets</a>
    @endif
</section>
