@extends('marketplace.tr.layout')
@section('title','Claim this profile')
@section('body')
<h3>{{ $business->name }}</h3>
<p>{{ $business->story }}</p>
@if($pending)
<p role="status">Your ownership request is awaiting admin review.</p>
<a class="textlink" href="{{ route('marketplace.public.tr') }}#directory">Back to makers</a>
@elseif($member)
<form method="post">@csrf
<p>Request ownership as {{ $member->email }}. A {{ \App\Services\Marketplace\MarketplaceBrand::name() }} admin will check your connection to this business before granting access.</p>
<label>Business website<input name="website" type="url" placeholder="https://example.com" value="{{ old('website') }}" maxlength="500"></label>
<label>How can we verify your role?<textarea required name="evidence" minlength="15" maxlength="1500" rows="4" placeholder="Your role and a public business page or organizer reference. Leave out passwords and sensitive documents.">{{ old('evidence') }}</textarea></label>
<button class="primary">Request admin review</button>
</form>
@else
<p>Use your business account. We’ll bring you back to request ownership of this listing.</p>
<form method="post">@csrf
    <button name="entry" value="join" class="primary">Create an account</button>
    <button name="entry" value="login" class="outline">Sign in</button>
</form>
<a class="textlink" href="{{ route('marketplace.public.tr.connect',$business->id) }}">Invite the owner or get notified</a>
@endif
@endsection
