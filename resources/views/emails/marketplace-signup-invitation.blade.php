@extends('emails.marketplace-letter', ['preheader' => $intro])
@section('body')
    <p style="margin:0 0 18px">{{ $intro }}</p>
    @include('emails.partials.marketplace-action', ['target' => $joinUrl, 'label' => $action])
    @include('emails.partials.marketplace-welcome')
@endsection
@section('note')
    One-time invitation · No subscription started<br>
    <a href="{{ $helpUrl }}" clicktracking="off" style="color:#344c3b">Get help</a>
@endsection
