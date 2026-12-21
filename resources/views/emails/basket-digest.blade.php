@extends('emails.marketplace-letter', ['title' => 'Your makers this week', 'eyebrow' => 'Market Monday'])
@section('body')
    @foreach($groups as $rows)
        @php($event = $rows->first())
        <h2 style="margin:16px 0 5px;font:normal 23px Georgia,serif">{{ $event->name }}</h2>
        <p style="margin:0 0 12px">{{ \Illuminate\Support\Carbon::parse($event->starts_at)->timezone($event->timezone)->format('D, M j, Y · g:i a T') }}<br>{{ $event->address }}</p>
        @foreach($rows as $row)
            <p style="margin:0 0 10px"><strong>{{ $row->maker_name }}</strong> @if($row->booth) · Booth {{ $row->booth }} @endif</p>
        @endforeach
        @include('emails.partials.marketplace-action', ['target' => route('marketplace.public.markets.show', $event->slug), 'label' => 'View market'])
    @endforeach
@endsection
@section('note')
    You subscribed to event alerts from these makers. <a clicktracking="off" href="{{ $unsubscribe }}">Unsubscribe from Market Monday emails</a>.
@endsection
