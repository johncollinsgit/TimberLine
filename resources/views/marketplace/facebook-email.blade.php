@extends('marketplace.layout')
@section('title', 'Connect Facebook')
@section('content')
    <section class="account-entry" aria-labelledby="facebook-email-title">
        <h1 id="facebook-email-title">{{ $shopper ? 'Your Shopper profile' : 'Connect Facebook to your account' }}</h1>
        <p>We’ll email a link to confirm it’s you.</p>
        <form class="stack" method="post" action="{{ route('marketplace.public.facebook.email.send') }}">
            @csrf
            @if($shopper)
                <label>First and last name<input name="name" value="{{ old('name', $name) }}" autocomplete="name" maxlength="100"></label>
                @if($photo)<label class="join-photo"><input type="checkbox" name="use_photo" value="1" @checked(old('use_photo'))>Use my Facebook photo</label>@endif
            @endif
            <label>Email address<input type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required maxlength="254"></label>
            <button class="button">Send confirmation link</button>
        </form>
        <a href="{{ route('marketplace.public.account') }}">Back to sign in</a>
    </section>
@endsection
