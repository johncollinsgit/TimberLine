@extends('emails.marketplace-letter', ['title' => 'Weather update', 'eyebrow' => 'Market day', 'preheader' => $message])
@section('body')
    <p style="margin:0 0 18px">{{ $message }}</p>
    @include('emails.partials.marketplace-action', ['target' => $url, 'label' => $order ? 'View pickup order' : 'View update'])
@endsection
@section('note')
    <a clicktracking="off" href="{{ $unsubscribe }}">Unsubscribe from all event emails</a>
@endsection
