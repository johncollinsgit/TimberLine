@extends('emails.marketplace-letter', ['title' => $passwordSetup ? 'Set your password' : 'Sign in to '.\App\Services\Marketplace\MarketplaceMailBrand::name(), 'eyebrow' => 'Your account', 'preheader' => 'A one-time link that expires in 15 minutes.'])
@section('body')
    <p style="margin:0 0 20px">{{ $passwordSetup ? 'Confirm your email to choose a new password.' : 'Open this link to confirm your sign-in.' }} It works once and expires in 15 minutes.</p>
    @include('emails.partials.marketplace-action', ['target' => $signInUrl, 'label' => $passwordSetup ? 'Set password' : 'Sign in'])
@endsection
@section('note')
    If you didn’t request this link, you can ignore this email.
@endsection
