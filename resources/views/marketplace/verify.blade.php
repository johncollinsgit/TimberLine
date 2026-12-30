@extends('marketplace.layout')
@section('title', 'Confirm sign-in')
@section('content')
@php($quickMaker = $role === 'maker' && request()->boolean('quick_maker') && !request()->boolean('password_setup'))
@php($signup = request()->boolean('remember_workspace') && ($quickMaker || request()->boolean('password_setup')) && !$followMaker && !$socialLogin)
@if($signup)
    @push('head') @vite('resources/js/marketplace-account.js') @endpush
@endif
<div @class(['page-shell craft-auth', 'join-confirm' => $signup])><div class="auth-print" aria-hidden="true"></div><section class="panel">
    @if($signup)
    <span class="craft-kicker">{{ match ($role) { 'maker' => 'Maker signup', 'market' => 'Organizer signup', default => 'Market account' } }}</span>
    <h1>Confirm your email</h1>
    <p>Confirm to sign in to {{ $marketBrand::name() }}{{ $quickMaker ? ' and continue to your shop.' : ' and set your password.' }}</p>
    @else
    <span class="craft-kicker">Market account</span><h1>One more click.</h1>
    <p>@if($followMaker)Confirm to sign in and follow <strong>{{ $followMaker->name }}</strong>.@else Confirm here to sign in to {{ $marketBrand::name() }}.@endif</p>
    @if(request()->boolean('password_setup'))<p>Next, choose a password for your account.</p>@endif
    @if($socialLogin)<p>Confirm to connect {{ ucfirst($socialLogin['provider']) }} to this market account for future sign-ins.</p>@endif
    @endif
    <form method="post" action="/account/verify/{{ $token }}">@csrf <input type="hidden" name="role" value="{{ $role }}">
        @if(request()->boolean('password_setup'))<input type="hidden" name="password_setup" value="1">@endif
        @if($quickMaker)<input type="hidden" name="quick_maker" value="1">@endif
        @if(request()->boolean('remember_workspace'))<input type="hidden" name="remember_workspace" value="1">@endif
        @foreach(Arr::except(\App\Services\Marketplace\MemberSession::makerClaimIntent(request()->only('role', 'claim_maker')), 'role') as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        @foreach(\App\Services\Marketplace\MemberSession::shopperIntent(request()->only(\App\Services\Marketplace\MemberSession::SHOPPER_DESTINATIONS)) as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        @if(request()->boolean('returning'))<input type="hidden" name="returning" value="1">@endif
        @foreach(Arr::except(\App\Services\Marketplace\MemberSession::organizerIntent(request()->only('role', 'claim_market', 'action')), 'role') as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        @if($returnMaker)<input type="hidden" name="maker" value="{{ $returnMaker }}">@endif @if($security)<input type="hidden" name="security" value="1">@endif@if($followMaker)<input type="hidden" name="follow_key" value="{{ request('follow_key') }}">@endif<button class="button">{{ $socialLogin ? 'Connect '.ucfirst($socialLogin['provider']).' and sign in' : ($followMaker ? 'Sign in and follow' : 'Confirm sign-in') }}</button></form>
</section></div>
@endsection
