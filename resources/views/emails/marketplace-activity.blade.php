@extends('emails.marketplace-letter', ['title' => 'New activity', 'eyebrow' => 'Your account', 'preheader' => $lines->first()])
@section('body')
    @foreach($lines as $line)
        <p style="margin:0 0 14px">{{ $line }}</p>
    @endforeach
    @include('emails.partials.marketplace-action', ['target' => $url, 'label' => 'View notifications'])
@endsection
@section('note')
    <a clicktracking="off" style="color:#344c3b" href="{{ $preferences }}">Manage activity emails</a>
@endsection
