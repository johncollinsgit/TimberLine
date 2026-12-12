@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleContext' => 'Everbranch', 'consoleTitle' => 'Pay event links', 'consoleTab' => 'hq', 'consoleBase' => route('marketplace.operator.index')])
@section('title', 'Pay event links')
@push('head')
<style>
.pay-link{max-width:900px;margin:1rem auto 4rem;overflow-wrap:anywhere}.pay-link h1,.pay-link h2{font:normal clamp(1.6rem,4vw,2.3rem)/1.12 Georgia,serif;margin:.6rem 0}.pay-link h1{font-size:clamp(2.3rem,6vw,3.8rem)}.pay-link p{max-width:65ch;line-height:1.52}.pay-link section{margin-top:1.4rem;padding:clamp(15px,4vw,28px);border-radius:16px;background:#fffdf7;border:1px solid #d9dccd}.pay-link .pick{display:flex;flex-wrap:wrap;gap:.8rem 1.3rem;align-items:end;margin:1rem 0}.pay-link .pick label{display:grid;gap:.45rem;min-width:0;flex:1 1 225px}.pay-link .pick :is(input,select){width:100%;min-width:0;background:white;border:1px solid #9aa897;border-radius:7px;min-height:46px;padding:.4rem;font:inherit}.pay-link .co-option{display:flex;align-items:center;gap:.6rem;line-height:1.4;margin:1rem 0}.pay-link .co-option input{width:21px;height:21px;flex:none}.pay-link .listing{display:block;border-top:1px solid #d9dccd;padding:.9rem 0}.pay-link .listing a{font-weight:650;text-underline-offset:.25rem}.pay-link small{display:block;font-size:.9rem;color:#475c4e;line-height:1.6}.pay-link summary{cursor:pointer;padding:.6rem 0;font-weight:600}
</style>
@endpush
@section('content')
<div class="pay-link">
    <a class="text-link" href="{{ route('marketplace.operator.hq') }}#market-programs">Markets &amp; Makers HQ</a>
    <h1>Pay event links</h1>
    <p>Choose the exact market date, maker and reviewed Everbranch Pay event. A match lets a shopper use a qualifying in-person receipt for a passport stamp. It never creates a sale or a payment.</p>
    @if(!$market)
        <section>
            <h2>Find a market date</h2>
            <p>Only published dates with an approved maker connected to an Everbranch workspace appear here.</p>
            <form class="pick" method="get" action="{{ route('marketplace.operator.programs') }}">
                <label>Market name<input name="search" type="search" maxlength="120" value="{{ $search }}"></label>
                <button class="button secondary">Find dates</button>
            </form>
            @forelse($markets as $event)
                <div class="listing">
                    <a href="{{ route('marketplace.operator.programs', ['market_id' => $event->id]) }}">{{ $event->name }}</a>
                    <small>{{ $event->dateLabel() }} · {{ $event->address }}</small>
                </div>
            @empty
                <p>No eligible dates found. Check the approved vendor list and the maker’s workspace.</p>
            @endforelse
            {{ $markets->links() }}
        </section>
    @else
        <section>
            <a class="text-link" href="{{ route('marketplace.operator.programs') }}">Change market</a>
            <h2>{{ $market->name }}</h2>
            <p>{{ $market->dateLabel() }} · {{ $market->address }}</p>
            <form class="pick" method="get" action="{{ route('marketplace.operator.programs') }}">
                <input type="hidden" name="market_id" value="{{ $market->id }}">
                <label>Confirmed maker
                    <select name="maker_id" required>
                        <option value="">Choose a maker</option>
                        @foreach($makers as $participant)
                            <option value="{{ $participant->id }}" @selected($maker?->id === $participant->id)>{{ $participant->name }} · Workspace #{{ $participant->tenant_id }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="button secondary">Find Pay events</button>
            </form>
            @if($maker)
                <div class="listing">
                    <h2>{{ $maker->name }}</h2>
                    <p>Workspace #{{ $maker->tenant_id }} · Only reviewed inventory events with a matching date and stock pool appear here.</p>
                    @if($events)
                        <form method="post" action="{{ route('marketplace.operator.programs.link') }}">
                            @csrf
                            <input type="hidden" name="market_id" value="{{ $market->id }}">
                            <input type="hidden" name="maker_id" value="{{ $maker->id }}">
                            <input type="hidden" name="tenant_id" value="{{ $maker->tenant_id }}">
                            <div class="pick"><label>Reviewed Pay event
                                <select name="event_id" required>
                                    <option value="">Choose the event</option>
                                    @foreach($events as $id => $name)<option value="{{ $id }}">{{ $name }} · #{{ $id }}</option>@endforeach
                                </select>
                            </label></div>
                            <label class="co-option"><input type="checkbox" name="confirmed" value="1" required>I checked the date, event and maker’s workspace against the register records.</label>
                            <button class="button">Link Pay event</button>
                        </form>
                    @else
                        <p>No reviewed events match. Check the event dates and stock pool in the maker’s inventory workspace.</p>
                    @endif
                </div>
            @endif
        </section>
    @endif
    <section>
        <h2>Current links</h2>
        @forelse($connections as $connection)
            @php
                $map = $connection->payload;
                $date = $dates->get($connection->subject_id);
            @endphp
            <div class="listing">
                <strong>{{ $date?->name ?? 'Market #'.$connection->subject_id }} · {{ $names[$map['maker_id']] ?? 'Maker #'.$map['maker_id'] }}</strong>
                <small>{{ $date?->dateLabel() }} · Workspace #{{ $map['tenant_id'] }} · Pay event #{{ $map['event_id'] }}</small>
                <details><summary>Remove this link</summary>
                    <form method="post" action="{{ route('marketplace.operator.programs.revoke', $connection->id) }}">
                        @csrf
                        <label class="co-option"><input type="checkbox" name="confirmed" value="1" required>I understand this stops receipt verification for this event, including future checks on unredeemed perks.</label>
                        <button class="button secondary">Remove link</button>
                    </form>
                </details>
            </div>
        @empty
            <p>No Pay events linked yet.</p>
        @endforelse
        {{ $connections->links() }}
    </section>
</div>
@endsection
