@push('head')
    @vite('resources/js/marketplace-plus-feature.js')
@endpush
@php
    $first = $films[0];
    $forShop = isset($shop);
    $available = $forShop ? null : $markets->reject(fn ($event) => $event->requested);
@endphp
<section class="mp-feature" data-plus-feature="{{ $forShop ? 'maker' : 'organizer' }}"
         data-playlist="{{ json_encode($films, JSON_THROW_ON_ERROR) }}" aria-label="Maker Plus Shorts">
    <div class="mp-card">
        <video muted playsinline controls preload="none" controlslist="nodownload" disablepictureinpicture
               aria-label="{{ $first['title'] }}" poster="{{ $first['poster'] }}" src="{{ $first['video'] }}">
            <track kind="captions" srclang="en" label="English" src="{{ $first['captions'] }}">
        </video>
        <div class="mp-story">
            <div class="mp-brand"><span class="mp-ticket" aria-hidden="true">+</span> Maker Plus</div>
            <h2 data-mp-title>{{ $first['title'] }}</h2>
            <p>{{ $forShop ? 'Show regulars where to find your booth, share your next market and plan for a profitable day.' : 'See how makers can share their market dates and help shoppers find the right booth.' }}</p>
            <div class="mp-controls" role="group" aria-label="Short controls" hidden>
                <button type="button" data-mp-step="-1" aria-label="Previous Short"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m14 6-6 6 6 6"/></svg></button>
                <span data-mp-count>1 / {{ count($films) }}</span>
                <button type="button" data-mp-step="1" aria-label="Next Short"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m10 6 6 6-6 6"/></svg></button>
                <button type="button" data-mp-sound aria-label="Sound" aria-pressed="false">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M3 9h4l5-4v14l-5-4H3z"/>
                        <path class="mp-muted" d="m16 9 6 6m0-6-6 6"/>
                        <path class="mp-audible" d="M16 8q4 4 0 8m3-11q7 7 0 14"/>
                    </svg>
                    <span>Sound off</span>
                </button>
            </div>
        </div>
        <div class="mp-actions">
            <a class="mp-discover" data-mp-discover href="{{ $first['discover'] }}">Discover Maker Plus</a>
            @if($forShop)
                @if($trial)
                    <a class="mp-request" href="{{ route('marketplace.public.plus.workspace', $shop->id) }}">View my Maker Plus trial</a>
                @elseif($pending)
                    <strong>Invitation requested</strong>
                    <small>Your shop’s request is with the market team. Your trial hasn’t started.</small>
                @else
                    <form method="post" action="{{ route('marketplace.public.plus.invite', $shop->id) }}">
                        @csrf
                        <input type="hidden" name="source" value="dashboard">
                        <button class="mp-request" type="submit">Request an invite</button>
                        <small>Your free {{ \App\Services\Marketplace\PilotPolicy::current()['trial_days'] }} days start when Market Monday is ready and the team grants your trial. No card required.</small>
                    </form>
                @endif
            @elseif($available->isEmpty())
                <strong>Invitation requested</strong>
                <small>The market team has your request. Each maker chooses whether to join.</small>
            @else
                <form method="post" action="{{ route('marketplace.public.plus.organizer-invite') }}">
                    @csrf
                    @if($markets->count() > 1)
                        <label>Market
                            <select name="market_id" required>
                                @foreach($markets as $event)
                                    <option value="{{ $event->id }}" @disabled($event->requested) @selected($event->id === $available->first()->id)>{{ $event->name }} · {{ $event->dateLabel() }}{{ $event->requested ? ' · Requested' : '' }}</option>
                                @endforeach
                            </select>
                        </label>
                    @else
                        <input type="hidden" name="market_id" value="{{ $available->first()->id }}">
                    @endif
                    <button class="mp-request" type="submit">Request an invite</button>
                    <small>Request an invitation for {{ $markets->count() === 1 ? $available->first()->name : 'the selected market' }}. Makers choose whether to join.</small>
                </form>
            @endif
        </div>
    </div>
</section>
