@extends('marketplace.layout')
@section('title', 'Connect Facebook')
@section('content')
    <section class="account-entry" aria-labelledby="facebook-email-title">
        <h1 id="facebook-email-title">Connect Facebook to your account</h1>
        <p>Enter the email you use for Markets &amp; Makers, or the email you want to join with. We’ll send you a link to confirm it.</p>
        <form class="stack" method="post" action="{{ route('marketplace.public.facebook.email.send') }}">
            @csrf
            <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required maxlength="254"></label>
            <button class="button">Send confirmation link</button>
        </form>
        <a href="{{ route('marketplace.public.account') }}">Back to sign in</a>
    </section>
@endsection
