@extends('emails.marketplace-letter', ['title' => $maker->name, 'eyebrow' => 'Your shop', 'preheader' => $step])
@section('body')
    <p style="margin:0 0 20px">{{ $step }}</p>
    @include('emails.partials.marketplace-action', ['target'=>$url, 'label'=>'Continue setup'])
@endsection
@section('note')
    You requested this one-time reminder.
@endsection
