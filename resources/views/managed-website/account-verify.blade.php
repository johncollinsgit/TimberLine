@extends('managed-website.store-layout')
@section('store-content')
@php($sawyer = data_get($site->settings, 'theme_key') === 'sawyer-naturals')
<section class="{{ $sawyer ? 'sn-wrap' : 'store-shell' }}" style="max-width:760px;padding-top:clamp(24px,5vw,64px);text-align:center"><h1 class="{{ $sawyer ? 'sn-title' : '' }}">Finish signing in</h1><p class="{{ $sawyer ? 'sn-copy' : 'store-copy' }}">Confirm to finish signing in on this device.</p><form method="POST" action="{{ route('managed-website.store.account.consume', ['token' => $token]) }}">@csrf<button class="{{ $sawyer ? 'sn-btn' : 'store-button' }}" type="submit" style="min-height:46px">Open my account</button></form></section>
@endsection
