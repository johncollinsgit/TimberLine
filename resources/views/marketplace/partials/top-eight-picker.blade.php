<section class="top-eight-picker" aria-labelledby="top-eight-picker-heading">
    <div class="finds-heading">
        <h2 id="top-eight-picker-heading">Add makers</h2>
        <a class="button secondary" href="{{ route('marketplace.public.account.favorites', ['view' => 'makers']) }}">Your Top 8</a>
    </div>
    @if($profileTopEight)<p class="top-eight-sharing-note">Your Top 8 appears on your public profile.</p>@endif
    @if($shareKey)<p class="top-eight-sharing-note">Adding a maker updates your shared list and can notify the shop.</p>@endif
    <form class="top-eight-search" method="get" action="{{ route('marketplace.public.account.favorites') }}">
        <input type="hidden" name="view" value="makers">
        <input type="hidden" name="add" value="1">
        <label class="sr-only" for="top-eight-maker-search">Maker name or city</label>
        <input id="top-eight-maker-search" type="search" name="maker_q" value="{{ $makerQuery }}" maxlength="100" placeholder="Maker name or city">
        <button class="button secondary">Search</button>
    </form>
    @if($choices->isEmpty())
        <p>{{ $makerQuery !== '' ? 'No makers match your search.' : 'No more makers to add.' }}</p>
        @if($makerQuery !== '')
            <a class="button secondary" href="{{ route('marketplace.public.account.favorites', ['view' => 'makers', 'add' => 1]) }}">Clear search</a>
        @endif
    @else
        <ul class="top-eight-choices">
            @foreach($choices as $maker)
                <li>
                    <a class="top-eight-choice" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                        @if($photo = app(\App\Services\Marketplace\MakerProfile::class)->coverImage($maker) ?? $maker->avatarUrl())
                            <img src="{{ $photo }}" alt="" width="60" height="60" loading="lazy">
                        @else
                            @include('marketplace.partials.craft-avatar')
                        @endif
                        <span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span>
                    </a>
                    <form method="post" action="{{ route('marketplace.public.account.top-eight.maker', $maker->slug) }}">
                        @csrf
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="shared" value="{{ $shareKey ? 1 : 0 }}">
                        <input type="hidden" name="on_profile" value="{{ $profileTopEight ? 1 : 0 }}">
                        <input type="hidden" name="from" value="picker">
                        @if($makerQuery !== '')<input type="hidden" name="maker_q" value="{{ $makerQuery }}">@endif
                        <button class="button">{{ $shareKey ? 'Add to shared list' : 'Add' }}<span class="sr-only"> {{ $maker->name }}</span></button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
    {{ $choices->links('marketplace.partials.pagination') }}
</section>
