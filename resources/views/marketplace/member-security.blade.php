@extends('marketplace.layout')
@section('title', 'Sign-in security')
@section('content')
<div class="page-shell craft-auth member-security"><div class="auth-print" aria-hidden="true"></div><section class="panel stack">
    <a class="text-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    <h1>Sign-in security</h1>
    <form method="post" action="{{ route('marketplace.public.account.link') }}">@csrf
        <input type="hidden" name="email" value="{{ $identity->email }}"><input type="hidden" name="entry" value="signin"><input type="hidden" name="password_setup" value="1">
        <button class="text-link">Email me a link to set or change my password</button>
    </form>
    <p>Authenticator sign-in is <strong>{{ $enabled ? 'on' : 'off' }}</strong> for {{ $identity->email }}.</p>
    @if(!$recent)
        <p>Confirm your email again to change your security settings.</p>
        <form method="post" action="{{ route('marketplace.public.account.link') }}">@csrf
            <input type="hidden" name="role" value="customer"><input type="hidden" name="security" value="1"><input type="hidden" name="email" value="{{ $identity->email }}">
            <button class="button">Email me a confirmation link</button>
        </form>
    @elseif($enabled)
        <p>{{ $remaining }} single-use recovery {{ Str::plural('code', $remaining) }} left. Save a new set if you’re running low.</p>
        <form method="post" class="stack" action="{{ route('marketplace.public.account.recovery.replace') }}">@csrf
            <label>Authenticator or recovery code<input name="authenticator_code" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="64" required></label>
            <button class="button">Replace recovery codes</button>
        </form>
        <details><summary>Turn off authenticator sign-in</summary>
            <p>Your saved recovery codes will expire. You can then set up a different authenticator app.</p>
            <form method="post" class="stack" action="{{ route('marketplace.public.account.authenticator.disable') }}">@csrf
                <label>Authenticator or recovery code<input name="authenticator_code" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="64" required></label>
                <button class="button secondary">Turn off authenticator sign-in</button>
            </form>
        </details>
    @elseif($secret)
        <h2>Connect your authenticator app</h2>
        <p>Scan this QR code in your app, or enter the setup key manually.</p>
        <img src="{{ $qr }}" width="224" height="224" alt="QR code for authenticator setup">
        <p>Setup key <code>{{ $secret }}</code></p>
        <form method="post" class="stack" action="{{ route('marketplace.public.account.authenticator.confirm') }}">@csrf
            <label>Six-digit code<input name="authenticator_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
            <button class="button">Confirm and get recovery codes</button>
        </form>
    @else
        <p>Add a six-digit code from an authenticator app to your email-link sign-in.</p>
        <form method="post" action="{{ route('marketplace.public.account.authenticator.start') }}">@csrf<button class="button">Set up an authenticator</button></form>
    @endif
</section></div>
@endsection
