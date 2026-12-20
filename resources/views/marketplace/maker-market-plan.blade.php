@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTitle'=>'Market dates', 'consoleTab'=>'markets'])
@section('title', 'Market dates · '.$maker->name)
@section('content')
@php
    $saved = session('plan_saved') && !$review;
    $picking = !$review && !$saved;
    $rows = $picking ? $markets : $markets->filter(fn ($m) => in_array($m->id, $selected, true) || $confirmed->has($m->id));
    $url = route('marketplace.public.maker.market-plan', $maker->id);
    $finder = app(\App\Services\Marketplace\MakerEventFinder::class);
    if ($saved) {
        $calls = app(\App\Services\Marketplace\MarketApplications::class)->availableCalls(collect($selected));
        $applications = \App\Models\Marketplace\MakerApplication::where('maker_id', $maker->id)->whereIn('market_id', $selected)->pluck('status', 'market_id');
    }
@endphp
<section class="market-plan" data-market-plan>
    <header>
        <div class="plan-step"><a href="/maker/{{ $maker->id }}?tab=markets">Find an event</a>
            @unless($saved)<span>Step {{ $review ? '2' : '1' }} of 2</span>@endunless
        </div>
        <h1>{{ $picking ? 'Where will you be?' : ($saved ? 'Your market dates' : 'Review your dates') }}</h1>
        @if($picking)
            <p>Check the dates you plan to sell. Only organizer-confirmed dates appear on your public page.</p>
        @elseif($review)
            <p>Saving your private plan won’t submit applications, reserve booths or change confirmed dates.</p>
        @else
            <p>Use the links below to follow up with organizers. Your plan stays private.</p>
        @endif
    </header>
    <form action="{{ route('marketplace.public.maker.market-plan.save', $maker->id) }}" method="post">
        @csrf
        <input type="hidden" name="revision" value="{{ $revision }}">
        @if($review)
            <input type="hidden" name="receipt" value="{{ $receipt }}">
            @foreach($selected as $id)<input type="hidden" name="choices[]" value="{{ $choices[$id] }}">@endforeach
        @endif
        @if($picking && $markets->isNotEmpty())
            <div class="plan-filter" data-plan-filter hidden>
                <label>@include('marketplace.partials.icon', ['name'=>'search'])
                    <input type="search" data-plan-search aria-label="Find a market, town or month" placeholder="Market, town or month" autocomplete="off">
                </label>
                <button type="button" aria-pressed="false" data-plan-only>My dates</button>
            </div>
            <p data-plan-none hidden>No matching dates. <button type="button" class="text-link" data-plan-reset>Show all</button></p>
        @elseif($review && !$selected)
            <p class="plan-clear">You haven’t picked any dates. Saving will clear your private selections.</p>
        @endif
        @foreach($rows->groupBy(fn ($m) => $m->starts_at->copy()->tz($m->timezone)->format('F Y')) as $month => $events)
            <section data-plan-month>
                <h2>{{ $month }}</h2>
                @foreach($events as $market)
                    @php
                        $chosen = in_array($market->id, $selected, true);
                        $booked = $confirmed->has($market->id);
                        $start = $market->starts_at->copy()->tz($market->timezone);
                        $end = $market->ends_at->copy()->tz($market->timezone);
                        $clock = fn ($time) => $time->format($time->minute ? 'g:i a' : 'g a');
                        $cover = $finder->picture($market);
                        $status = $participation->get($market->id);
                    @endphp
                    <article data-plan-date>
                        <label class="plan-date">
                            <span class="plan-picture">
                                <img src="{{ $cover['src'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" width="100" height="86">
                                <time datetime="{{ $start->toIso8601String() }}">{{ $start->format('D') }}<b>{{ $start->day }}</b></time>
                            </span>
                            <span class="plan-place">
                                <strong>{{ $market->name }}</strong>
                                <span>{{ $start->format('M j') }} · {{ $clock($start) }} – {{ $start->isSameDay($end) ? '' : $end->format('M j').' ' }}{{ $clock($end) }} {{ $end->format('T') }}</span>
                                <span>{{ $market->address }}</span>
                                @if($booked)
                                    <b>Confirmed @if(filled($confirmed->get($market->id))) · Booth {{ $confirmed->get($market->id) }}@endif</b>
                                @elseif(in_array($market->id, $changed, true))
                                    <b>Event changed · Check the new details</b>
                                @elseif($status)<b>{{ ucfirst($status) }}</b>
                                @elseif(!$picking)<b>Planned</b>@endif
                            </span>
                            @if($picking)
                                <input type="checkbox" @if($booked) checked disabled @else name="choices[]" value="{{ $choices[$market->id] }}" @checked($chosen) @endif>
                            @else
                                @include('marketplace.partials.icon', ['name'=>'check'])
                            @endif
                        </label>
                        @if(isset($cover['credit']) && $cover['scope'] !== 'craft')
                            <details class="plan-credit"><summary>Photo credit</summary>@include('marketplace.partials.event-credit')</details>
                        @endif
                        @if($saved)
                            <div class="plan-links">
                                <a href="{{ route('marketplace.public.markets.show', $market->slug) }}">Market details</a>
                                @if($applications->has($market->id))
                                    <a href="{{ route('marketplace.public.applications.apply', ['marketId'=>$market->id, 'maker'=>$maker->id]) }}">Application · {{ \App\Models\Marketplace\MakerApplication::STATES[$applications->get($market->id)] }}</a>
                                @elseif($status === 'invited')
                                    <a href="/maker/{{ $maker->id }}?tab=markets#market-{{ $market->id }}">Review invitation</a>
                                @elseif(!$status)
                                    @include('marketplace.applications.invitation', ['marketCall'=>$calls->get($market->id), 'applyingShop'=>$maker, 'callsLoaded'=>true])
                                @endif
                            </div>
                        @endif
                    </article>
                @endforeach
            </section>
        @endforeach
        @if($markets->isEmpty())
            <p>No upcoming market dates are listed yet. <a href="{{ route('marketplace.public.markets') }}" class="text-link">Browse markets</a></p>
        @endif
        <div class="plan-actions">
            @if($review)
                <button class="button secondary" name="action" value="edit">Edit dates</button>
                <button class="button" name="action" value="save">{{ $selected ? 'Save my dates' : 'Clear my dates' }}</button>
            @elseif($picking && $markets->count() > $confirmed->count())
                <output aria-live="polite" data-plan-count>{{ count($selected) }} selected</output>
                <button class="button" name="action" value="review">Review dates</button>
            @elseif($saved)
                <a class="button" href="{{ $url }}">Edit dates</a>
            @endif
        </div>
    </form>
    <a class="text-link" href="/maker/{{ $maker->id }}?tab=markets">Applications &amp; invitations</a>
</section>
@endsection
