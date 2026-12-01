@extends('dance.guest-portal')

@section('title', 'Parent sign-in')
@section('auth-heading', 'Your family portal')
@section('auth-intro', 'Enter your email for a secure link to register dancers and check your family’s requests. New families can start here too.')

@section('auth-form')
    @include('dance.email-link-form')
    <p class="dance-auth-switch"><a class="portal-link" href="/login">Sign in with an existing Everbranch account</a></p>
@endsection
