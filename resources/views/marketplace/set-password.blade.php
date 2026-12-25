@extends('marketplace.layout')
@section('title', 'Set your password')
@push('head')
@vite('resources/js/marketplace-account.js')
<style>
section.account-entry form.stack.pickup-signup{gap:8px}
section.account-entry form.stack.pickup-signup .setup-texts{display:flex;align-items:center;flex-direction:row;gap:10px;min-height:44px;cursor:pointer}
section.account-entry form.stack.pickup-signup .setup-texts input{width:21px;height:21px;min-height:0;accent-color:var(--leaf)}
section.account-entry form.stack.pickup-signup .button{font-size:15px;min-height:46px;padding:10px}
section.account-entry form.stack.pickup-signup .button.secondary{background:transparent;color:#234537;border:1px solid #95a999}
section.account-entry form.stack.pickup-signup .button.secondary:hover{background:#eef3ed}
@media(max-width:360px){section.account-entry form.stack.pickup-signup .button{font-size:14px}}
</style>
@endpush
@section('content')
<section class="account-entry">
    <h1>Set your password</h1>
    <form method="post" class="stack{{ ($pickupSignup ?? false) ? ' pickup-signup' : '' }}" action="{{ route('marketplace.public.password.save') }}">@csrf
        <label>New password<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password" aria-describedby="password-length"></label>
        <small id="password-length">Use at least 12 characters.</small>
        <label>Confirm password<input type="password" name="password_confirmation" required minlength="12" maxlength="72" autocomplete="new-password"></label>
        <div class="password-actions"><button type="button" data-password-toggle hidden>Show passwords</button></div>
        @if($pickupSignup ?? false)
            <input type="hidden" name="pickup_revision" value="{{ $pickupSignup }}">
            @if($offerTexts)
                <label class="setup-texts">
                    <input type="checkbox" name="setup_pickup_texts" value="1">
                    Add pickup texts
                </label>
            @endif
            <small>Email me pickup times and directions.</small>
            <button class="button" name="pickup_email" value="1">Sign up with pickup emails</button>
            <button class="button secondary" name="pickup_email" value="0">Sign up without pickup emails</button>
        @else
            <button class="button">Save password and continue</button>
        @endif
    </form>
</section>
@endsection
