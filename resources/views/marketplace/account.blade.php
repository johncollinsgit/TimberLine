@extends('marketplace.layout')
@section('title', $joining ? 'Create a customer account' : 'Your account')
@push('head') @vite('resources/js/marketplace-account.js') @endpush
@section('content')
<div class="page-shell customer-account">
@if(!$identity)
    <div class="customer-welcome">
        <section><p class="craft-kicker">Customer account</p><h1>{{ $joining ? 'Make yourself at home.' : 'Sign in to the market.' }}</h1>
            <p>{{ $joining ? 'Create your profile, follow your favorite makers and keep up with what they make.' : 'Open your profile, see the makers you follow, and check your orders or market pickups.' }}</p>
            <form action="{{ route('marketplace.public.account.link') }}" method="post" class="stack">@csrf
                @if(is_string(request('maker')))<input type="hidden" name="maker" value="{{ request('maker') }}">@endif
                <label>Email address<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required placeholder="you@example.com"></label>
                <button class="button">{{ $joining ? 'Email me a link to join' : 'Email me a sign-in link' }}</button>
                <p class="fine-print">Your link works once and expires in 15 minutes.</p>
            </form>
            @if($joining)<a class="text-link" href="{{ route('marketplace.public.account', request()->only('maker')) }}">Already a member? Sign in</a>
            @else<a class="text-link" href="{{ route('marketplace.public.join', request()->only('maker')) }}">New here? Create a customer account</a>@endif
        </section>
        <img src="/images/marketplace/pottery-workbench.webp" alt="" width="1140" height="760">
    </div>
@else
    <header class="customer-intro">
        @if($profile?->has_photo)<img class="customer-avatar" src="{{ route('marketplace.public.account.photo') }}" alt="Your profile photo">
        @else<span class="customer-avatar craft-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($identity->name ?: $identity->email, 0, 1)) }}</span>@endif
        <div><p class="craft-kicker">Customer profile</p><h1>{{ $identity->name ?: 'Your profile' }}</h1>@if($profile?->town)<p>{{ $profile->town }}</p>@endif</div>
    </header>
    @if($profile?->bio)<p class="customer-bio">{{ $profile->bio }}</p>@endif
    <nav class="feed-tabs" aria-label="Your account"><a href="#following">Following ({{ $followed->total() }})</a><a href="#profile">Edit profile</a><a href="#orders">Orders</a></nav>
    <section id="following"><div class="board-heading"><h2>Your makers</h2><a href="{{ route('marketplace.public.home', ['feed' => 'following']) }}">Open following feed →</a></div>
        @forelse($followed as $maker)<a class="board-maker" href="{{ route('marketplace.public.maker', $maker->slug) }}">@include('marketplace.partials.craft-avatar')<span><strong>{{ $maker->name }}</strong><small>{{ $maker->city }}</small></span><span aria-hidden="true">↗</span></a>
        @empty<p>Follow a maker from a post or their shop to see them here.</p><a class="text-link" href="{{ route('marketplace.public.home') }}#feed">Browse the maker feed →</a>@endforelse
        {{ $followed->links() }}
    </section>
    <section class="panel account-profile" id="profile"><h2>Edit your profile</h2><p>Your profile and followed makers are private to your account.</p>
        <form action="{{ route('marketplace.public.account.profile') }}" method="post" enctype="multipart/form-data" class="stack" data-profile-form>@csrf
            <label>Display name<input name="name" autocomplete="nickname" value="{{ old('name', $identity->name) }}" required maxlength="100"></label>
            <label>Town <small>(optional)</small><input name="town" autocomplete="address-level2" value="{{ old('town', $profile?->town) }}" maxlength="100"></label>
            <label>About you <small>(optional)</small><textarea name="bio" rows="2" maxlength="320">{{ old('bio', $profile?->bio) }}</textarea></label>
            <label>Profile photo <small>(JPEG, PNG or WebP)</small><input name="photo" type="file" accept="image/jpeg,image/png,image/webp"></label>
            <img class="customer-avatar" data-photo-preview hidden alt="New profile photo preview">
            @if($profile?->has_photo)<label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove current photo</label>@endif
            <div role="status" data-photo-status></div><button class="button">Save profile</button>
        </form>
    </section>
    <section id="orders"><h2>Your orders</h2>
        @forelse($orders as $order)<a class="order-summary panel" href="/account/orders/{{ $order->id }}"><div><strong>{{ $order->number }}</strong><p>{{ $order->created_at->format('M j, Y') }} · {{ $order->group_key === 'shipping' ? 'Shipping' : 'Market pickup' }} {{ $order->test_mode ? '· Test order' : '' }}</p></div><span>${{ number_format($order->total_cents/100,2) }} →</span></a>
        @empty<p>Orders placed with this email will appear here.</p><a class="text-link" href="/#shop">Shop handmade goods →</a>@endforelse{{ $orders->links() }}
    </section>
    <div class="account-foot"><p>Signed in as {{ $identity->email }}.</p><a class="text-link" href="/sell">Your maker workspace →</a>
        <form action="/account/logout" method="post">@csrf<button class="text-button">Sign out</button></form>
    </div>
@endif
</div>
@endsection
