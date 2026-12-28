@extends('emails.marketplace-letter', ['title' => $market->name, 'eyebrow' => ($sample ?? false) ? 'Test · Market reminder' : 'Tomorrow at the market', 'preheader' => $market->name.' · '.$when])
@section('body')
    <p style="margin:0 0 18px"><strong>{{ $when }}</strong><br>{{ $market->address }}</p>
    @include('emails.partials.marketplace-action', ['target' => $url, 'label' => 'View market & directions'])
@endsection
@section('note')
    @if($sample ?? false)
        Sample reminder. Your preferences are unchanged.
    @else
    You marked this date as attending.<br>
    <a clicktracking="off" style="color:#344c3b" href="{{ $unsubscribe }}">Manage email reminders</a>
    @endif
@endsection
