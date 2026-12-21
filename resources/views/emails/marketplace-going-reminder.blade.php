@extends('emails.marketplace-letter', ['title' => $market->name, 'eyebrow' => 'Tomorrow at the market', 'preheader' => $market->name.' · '.$when])
@section('body')
    <p style="margin:0 0 18px"><strong>{{ $when }}</strong><br>{{ $market->address }}</p>
    @include('emails.partials.marketplace-action', ['target' => $url, 'label' => 'View market & directions'])
@endsection
@section('note')
    You marked this date as attending.<br>
    <a clicktracking="off" style="color:#344c3b" href="{{ $unsubscribe }}">Manage email reminders</a>
@endsection
