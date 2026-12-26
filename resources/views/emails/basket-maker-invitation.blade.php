@extends('emails.marketplace-letter', ['title' => 'An invitation for '.$business, 'eyebrow' => 'Travelers Rest Farmers Market'])
@section('body')
    <p style="margin:0 0 18px">A member invited you to claim your listing. Sign in and request a review so we can verify ownership.</p>
    @include('emails.partials.marketplace-action', ['target' => $claimUrl, 'label' => 'Review your profile'])
    @include('emails.partials.marketplace-welcome')
@endsection
@section('note')
    This one-time invitation went to your listed business contact. No account or subscription was created.
    <a href="{{ route('marketplace.public.help') }}" clicktracking="off" style="color:#344c3b">Report a listing error</a>
@endsection
