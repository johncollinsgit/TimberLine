@extends('marketplace.tr.layout')
@section('title','Claim this profile')
@section('body')
<h3>{{ $business->name }}</h3>
<p>{{ $business->story }}</p>
@if($member)
<form method="post">@csrf
<p>Request ownership as {{ $member->email }}. A Markets &amp; Makers admin will check your connection to this business before granting access.</p>
<label>Business website<input name="website" type="url" placeholder="https://example.com" value="{{ old('website') }}" maxlength="500"></label>
<label>How can we verify your role?<textarea required name="evidence" minlength="15" maxlength="1500" rows="4" placeholder="Your role and a public business page or organizer reference. Leave out passwords and sensitive documents.">{{ old('evidence') }}</textarea></label>
<button class="primary">Request admin review</button>
</form>
@else
<p>Sign in with your business account, then return here to submit your claim.</p>
<a class="primary" href="{{ route('marketplace.public.account') }}" target="_blank" rel="noopener">Sign in</a>
<a class="outline" href="{{ request()->url() }}">Continue after sign-in</a>
@endif
@endsection
