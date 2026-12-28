@extends('emails.marketplace-letter', ['title' => ($sample ?? false) ? 'Test · Market preview' : 'Your makers this week', 'eyebrow' => 'Market Monday'])
@section('body')
    @foreach($groups as $rows)
        @php($event = $rows->first())
        <h2>{{ $event->name }}</h2>
        <p style="margin:0 0 12px">{{ \Illuminate\Support\Carbon::parse($event->starts_at)->timezone($event->timezone)->format('D, M j, Y · g:i a T') }}<br>{{ $event->address }}</p>
        @unless($sample ?? false)
        @foreach($rows as $row)
            <p style="margin:0 0 10px"><strong>{{ $row->maker_name }}</strong> @if($row->booth) · Booth {{ $row->booth }} @endif</p>
        @endforeach
        @endunless
        @include('emails.partials.marketplace-action', ['target' => route('marketplace.public.markets.show', $event->slug), 'label' => 'View market'])
    @endforeach
@endsection
@section('note')
    @if($sample ?? false)
        Sample digest. Your subscriptions are unchanged.
    @else
    You subscribed to event alerts from these makers. <a clicktracking="off" href="{{ $unsubscribe }}">Unsubscribe from Market Monday emails</a>.
    @endif
@endsection
