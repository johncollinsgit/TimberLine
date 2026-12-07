@extends('marketplace.layout')
@section('title', 'Confirm your sign-in')
@section('content')
<div class="page-shell craft-auth"><div class="auth-print" aria-hidden="true"></div><section class="panel">
    <h1>Confirm your sign-in</h1>
    <p>Enter the six-digit code from your authenticator app or one of your saved recovery codes.</p>
    <form method="post" action="{{ route('marketplace.public.account.challenge.verify') }}" class="stack">@csrf
        <label>Authenticator or recovery code<input name="authenticator_code" autocomplete="one-time-code" autocapitalize="off" spellcheck="false" maxlength="64" required autofocus></label>
        <button class="button">Sign in</button>
    </form>
    <a class="text-link" href="{{ route('marketplace.public.account') }}">Use another account</a>
</section></div>
@endsection
