@extends('marketplace.layout')
@section('title', 'Set your password')
@push('head') @vite('resources/js/marketplace-account.js') @endpush
@section('content')
<section class="account-entry">
    <h1>Set your password</h1>
    <form method="post" class="stack" action="{{ route('marketplace.public.password.save') }}" data-password-setup>@csrf
        <label>New password<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password" aria-describedby="password-length"></label>
        <small id="password-length">Use at least 12 characters.</small>
        <label>Confirm password<input type="password" name="password_confirmation" required minlength="12" maxlength="72" autocomplete="new-password" aria-describedby="password-mismatch"></label>
        <small id="password-mismatch" role="alert" hidden>Passwords don’t match. Check the second password.</small>
        <div class="password-actions"><button type="button" data-password-toggle hidden>Show passwords</button></div>
        <button class="button">Save password and continue</button>
    </form>
</section>
@endsection
