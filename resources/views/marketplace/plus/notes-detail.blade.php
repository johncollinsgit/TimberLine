<div class="mn-panel" data-event-notes>
    <div class="mn-top">
        <strong id="market-notes-title">What makers say</strong>
        <button type="button" data-close-notes hidden>Close</button>
    </div>
    @foreach($entries as $entry)
        @include('marketplace.plus.notes-card')
    @endforeach
    <a class="mn-button" href="{{ route('marketplace.public.plus.notes', $maker->id) }}">See all market notes</a>
</div>
