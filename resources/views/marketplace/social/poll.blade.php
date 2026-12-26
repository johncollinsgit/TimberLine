@if($entry->relationLoaded('circlePoll'))
    @include('marketplace.social.poll-style')
    @php
        $poll = $entry->getRelation('circlePoll');
        $remaining = now()->diffInSeconds($poll['ends'], false);
        $ended = $remaining <= 0;
        $units = (int) ceil($remaining / ($remaining > 3600 ? 3600 : 60));
        $canVote = !$ended && isset($viewer) && !($visitor ?? false)
            && \App\Services\Marketplace\CommunityPublishing::verified(request(), $viewer)
            && !$poll['removed'];
    @endphp
    <form data-circle-poll id="poll-{{ $entry->id }}" method="post" action="{{ route('marketplace.public.community.vote', $entry->id) }}">
        @csrf
        <fieldset>
            <legend class="sr-only">Choose one answer</legend>
            @foreach($poll['options'] as $label)
                @php
                    $number = $loop->iteration;
                    $selected = $number === $poll['choice'];
                    $percent = $poll['total'] ? round(100 * $poll['counts']->get($number, 0) / $poll['total']) : 0;
                    $show = $ended || $poll['choice'];
                @endphp
                <button type="submit" name="choice" data-option="{{ $number }}" value="{{ $selected ? 0 : $number }}"
                        aria-pressed="{{ $selected ? 'true' : 'false' }}" @disabled(!$canVote)
                        style="--poll-width:{{ $show ? $percent : 0 }}%">
                    <span class="mm-poll-dot" aria-hidden="true"></span>
                    <span>{{ $label }}</span>
                    <span data-percent>{{ $show ? $percent.'%' : '' }}</span>
                </button>
            @endforeach
        </fieldset>
        <small><span data-votes>{{ $poll['total'] }} {{ Str::plural('vote', $poll['total']) }}</span> ·
            @if($ended) Closed
            @else Ends in <time datetime="{{ $poll['ends']->toIso8601String() }}">{{ $units }} {{ Str::plural($remaining > 3600 ? 'hour' : 'minute', $units) }}</time>
            @endif
        </small>
        @if(!$ended && !isset($viewer))
            <a class="button compact secondary" href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'entry-'.$entry->id]) }}">Sign in to vote</a>
        @endif
        <span data-poll-note role="status"></span>
    </form>
@endif
