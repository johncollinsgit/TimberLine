@extends('emails.marketplace-letter', ['title' => 'Your market date changed', 'eyebrow' => 'Market update', 'preheader' => $notice])
@section('body')
    <p style="margin:0 0 18px">{{ $notice }}</p>
    @include('emails.partials.marketplace-action', ['target' => $url, 'label' => 'View your market'])
@endsection
@section('note')
    <a clicktracking="off" href="{{ $unsubscribe }}">Unsubscribe from all event emails</a>
@endsection
