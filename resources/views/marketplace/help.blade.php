@extends('marketplace.layout')
@section('title', 'Help & Support')
@section('content')
<section class="page-shell narrow stack">
<h1>Help &amp; Support</h1>
<p>For help with an order, include its order number and the maker’s name.</p>
<nav class="creator-links" aria-label="Help topics"><a class="text-link" href="{{ route('marketplace.public.account') }}#orders">Your orders</a><a class="text-link" href="/policies/shipping">Shipping and pickup</a><a class="text-link" href="/policies/return">Returns</a></nav>
@if($member)
<form class="panel stack" method="post" action="{{ route('marketplace.public.help.send') }}">@csrf
    <input type="hidden" name="request_id" value="{{ old('request_id', (string) Str::uuid()) }}">
    <h2>Contact the team</h2>
    <p>We can reply to {{ $member->email }}.</p>
    <label>Topic<select name="topic">@foreach(['Orders','Pickup','Shopify','Account','Other'] as $topic)<option @selected(old('topic') === $topic)>{{ $topic }}</option>@endforeach</select></label>
    <label>How can we help?<textarea name="message" required minlength="5" maxlength="3000">{{ old('message') }}</textarea></label>
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <button class="button">Send support request</button>
</form>
@else
<a class="button" href="{{ route('marketplace.public.account') }}">Sign in to contact support</a>
@if(config('marketplace.support_phone'))<a class="text-link" href="sms:{{ config('marketplace.support_phone') }}">Trouble signing in? Text the support team</a>@endif
@endif
</section>
@endsection
