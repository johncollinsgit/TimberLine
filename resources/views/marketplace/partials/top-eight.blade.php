<ol class="top-eight-list">
    @foreach($makers as $maker)
        <li>
            <a class="top-eight-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">
                @if($cover = app(\App\Services\Marketplace\MakerProfile::class)->coverImage($maker))
                    <img class="top-eight-cover" src="{{ $cover }}" loading="lazy" alt="" width="360" height="160">
                @endif
                <span class="top-eight-rank" aria-hidden="true">{{ $loop->iteration }}</span>
                @include('marketplace.partials.craft-avatar')
                <span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span>
            </a>
            @if($editable)
                <div class="top-eight-controls">
                    @if($makers->count() > 1)
                    <form method="post" action="{{ route('marketplace.public.account.top-eight.maker', $maker->slug) }}">
                        @csrf<input type="hidden" name="from" value="favorites"><input type="hidden" name="action" value="rank"><input type="hidden" name="view" value="makers">
                        <label>
                            <span class="sr-only">Position for {{ $maker->name }}</span>
                            <select name="position">
                                @for($rank = 1; $rank <= $makers->count(); $rank++)
                                    <option value="{{ $rank }}" @selected($loop->iteration === $rank)>#{{ $rank }}</option>
                                @endfor
                            </select>
                        </label>
                        <button class="text-button">Move<span class="sr-only"> {{ $maker->name }}</span></button>
                    </form>
                    @endif
                    <form method="post" action="{{ route('marketplace.public.account.top-eight.maker', $maker->slug) }}">
                        @csrf<input type="hidden" name="from" value="favorites"><input type="hidden" name="action" value="remove"><input type="hidden" name="view" value="makers">
                        <button class="text-button">Remove<span class="sr-only"> {{ $maker->name }}</span></button>
                    </form>
                </div>
            @endif
        </li>
    @endforeach
</ol>
