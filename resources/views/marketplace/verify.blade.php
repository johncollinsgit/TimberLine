@extends('marketplace.layout')
@section('title', 'Confirm sign-in')
@section('content')
<div class="page-shell craft-auth"><div class="auth-print" aria-hidden="true"></div><section class="panel">
    <span class="craft-kicker">Market account</span><h1>One more click.</h1>
    <p>Confirm here to sign in to Markets &amp; Makers.</p>
    <form method="post" action="/account/verify/{{ $token }}">@csrf <input type="hidden" name="role" value="{{ $role }}">@if($returnMaker)<input type="hidden" name="maker" value="{{ $returnMaker }}">@endif @if($security)<input type="hidden" name="security" value="1">@endif<button class="button">Confirm sign-in</button></form>
</section></div>
@endsection
