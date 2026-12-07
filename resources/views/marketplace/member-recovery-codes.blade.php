@extends('marketplace.layout')
@section('title', 'Save your recovery codes')
@section('content')
<div class="page-shell craft-auth member-security"><div class="auth-print" aria-hidden="true"></div><section class="panel stack">
    <h1>Save your recovery codes</h1>
    <p>Each code works once after you confirm your email link. Store them in a password manager or print this page and keep it somewhere safe. You can see these codes only here.</p>
    <ul>@foreach($codes as $code)<li><code>{{ $code }}</code></li>@endforeach</ul>
    <a class="button" href="{{ route('marketplace.public.account.security') }}">I’ve saved my codes</a>
</section></div>
@endsection
