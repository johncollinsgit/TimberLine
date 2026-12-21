@if(\App\Services\Marketplace\MarketplaceMailBrand::preview())
    @include('emails.basket-digest')
@else
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Market Monday · Markets &amp; Makers</title></head>
<body style="margin:0;background:#f3f2e9;color:#223a28;font:16px/1.5 Arial,sans-serif"><div style="max-width:580px;margin:auto;background:#fffdf5;padding:28px">
<p><strong>Markets &amp; Makers</strong></p><h1 style="font:32px Georgia,serif">Market Monday</h1>
<p>Here’s where to find your makers this week.</p>
@foreach($groups as $rows)
    @php($event=$rows->first())
    <h2>{{ $event->name }}</h2><p>{{ \Illuminate\Support\Carbon::parse($event->starts_at)->timezone($event->timezone)->format('D, M j, Y · g:i a T') }}<br>{{ $event->address }}</p>
    <ul>@foreach($rows as $row)<li>{{ $row->maker_name }} @if($row->booth) · Booth {{ $row->booth }} @endif</li>@endforeach</ul>
    <a href="{{ route('marketplace.public.markets.show',$event->slug) }}">View and save this event</a>
@endforeach
<p>You subscribed to event alerts from these makers. <a href="{{ $unsubscribe }}">Unsubscribe from Market Monday emails</a>.</p></div></body></html>
@endif
