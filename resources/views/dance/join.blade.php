@extends('dance.guest-portal')

@section('title', 'Family sign-up')
@section('auth-heading', 'Family sign-up')
@section('auth-intro', 'Enter a parent or guardian’s email. We’ll send a secure link to open your family portal and register your dancers.')

@section('auth-form')
    @include('dance.email-link-form')
    <p class="dance-auth-switch"><a class="portal-link" href="/login">Sign in with an existing Everbranch account</a></p>
@endsection
