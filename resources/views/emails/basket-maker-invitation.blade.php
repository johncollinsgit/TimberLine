@extends('emails.marketplace-letter', ['title' => 'An invitation for '.$business, 'eyebrow' => 'Travelers Rest Farmers Market'])
@section('body')
    <p style="margin:0 0 18px">A member invited you to claim your listing. Sign in and request a review so we can verify ownership.</p>
    @include('emails.partials.marketplace-action', ['target' => $claimUrl, 'label' => 'Review your profile'])
    @if(!empty($welcomeUrl))
        <a href="{{ $welcomeUrl }}" clicktracking="off" style="display:block;margin:20px 0 0;background:#f5f2e8;border:1px solid #d8dfd0;border-radius:12px;color:#213e30;text-decoration:none;text-align:center">
            <img src="{{ $message->embed(public_path('images/marketplace/tent/john-welcome.jpg')) }}" alt="John and Sarah Collins" width="486" style="display:block;width:100%;max-width:100%;height:auto;border:0;border-radius:11px 11px 0 0">
            <strong style="display:block;padding:14px 6px;font:600 16px/1.25 Arial,sans-serif">Watch John’s welcome · 0:47</strong>
        </a>
    @endif
@endsection
@section('note')
    This one-time invitation went to your listed business contact. No account or subscription was created.
    <a href="{{ route('marketplace.public.help') }}" clicktracking="off" style="color:#344c3b">Report a listing error</a>
@endsection
