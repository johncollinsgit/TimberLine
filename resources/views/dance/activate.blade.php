@extends('dance.guest-portal')

@section('title', 'Open your family portal')
@section('auth-heading', 'Open your family portal')
@section('auth-intro')Continue with the sign-in link sent to {{ $email }}.@endsection

@section('auth-form')
    <form action="{{ $action }}" method="post" class="dance-auth-form">
        @csrf
        <button class="portal-button" type="submit">Continue to family registration</button>
    </form>
    <p class="dance-auth-switch"><a class="portal-link" href="/family/sign-in">Request a new link</a></p>
@endsection
