@extends('marketplace.layout')
@section('title', 'Request a fresh sign-in link')
@section('content')
<div class="page-shell craft-auth link-recovery"><div class="auth-print" aria-hidden="true"></div><section class="panel">
    <h1>{{ $heading }}</h1>
    @if(session('marketplace_identity'))
        <p>You’re signed in on this browser.</p>
        <a class="button" href="{{ route('marketplace.public.account') }}">Open your account</a>
    @else
        <p>{{ $message ?? 'Sign-in links work once and expire after 15 minutes. Request a new link to continue.' }}</p>
        <a class="button" href="{{ $retryUrl }}">{{ $retryLabel ?? 'Get a new link' }}</a>
    @endif
</section></div>
@endsection
