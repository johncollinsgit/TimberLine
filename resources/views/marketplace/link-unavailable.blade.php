@extends('marketplace.layout')
@section('title', 'Request a fresh sign-in link')
@section('content')
<div class="page-shell craft-auth"><div class="auth-print" aria-hidden="true"></div><section class="panel">
    <span class="craft-kicker">Market account</span><h1>Get a fresh sign-in link.</h1>
    <p>Sign-in links work once and expire after 15 minutes. Enter your email to get a new one.</p>
    <a class="button" href="{{ route('marketplace.public.account') }}">Get a new link</a>
</section></div>
@endsection
