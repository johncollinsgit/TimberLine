@extends('emails.marketplace-letter', ['title' => $market->name, 'eyebrow' => 'Maker application', 'preheader' => $market->name.' · '.$status])
@section('body')
    <p style="margin:0 0 16px"><strong>{{ $maker->name }}</strong><br>{{ $market->dateLabel() }}</p>
    <p style="margin:0 0 18px;padding:12px 14px;color:#344c3b;background:#edf1e8;border-radius:10px"><strong>{{ $status }}</strong></p>
    @include('emails.partials.marketplace-action', ['target' => $url, 'label' => 'View application'])
@endsection
@section('note')
    <a clicktracking="off" style="color:#344c3b" href="{{ $unsubscribe }}">Manage application emails</a>
@endsection
