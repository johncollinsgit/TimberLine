@extends('marketplace.layout')
@section('title', request()->routeIs('marketplace.public.maker.switch') ? 'Choose your shop' : 'Choose your Home')
@section('content')
@inject('profiles', 'App\Services\Marketplace\MakerProfile')
@php
    $homePicker = request()->routeIs('marketplace.public.account.home');
    $choices = [
        'setup' => ['Maker', 'Finish setting up my shop', 'bag'],
        'market' => ['Organizer', 'Market dashboard', 'markets'],
        'customer' => ['Shopper', 'Community', 'customers'],
    ];
@endphp
@if($homePicker)
<dialog class="home-picker shop-picker" data-home-dialog open aria-labelledby="choose-shop" aria-describedby="home-hint">
    <div class="home-scenery">
        <a href="{{ request()->boolean('first') ? $memberHome->url : route('marketplace.public.account').'#settings' }}" data-home-close aria-label="Close">
            <svg width="21" height="21" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2"><path d="m6 6 12 12M6 18 18 6"/></svg>
        </a>
    </div>
    <h1 id="choose-shop">Where’s home?</h1>
    <p id="home-hint">Pick your start page on this device. Change it anytime in Settings.</p>
@else
<section class="page-shell shop-picker" aria-labelledby="choose-shop">
    <h1 id="choose-shop">@yield('title')</h1>
    <p>Choose where Home and sign-in take you in this browser. You can switch anytime.</p>
@endif
    <div class="shop-picker-list">
        @foreach($shops as $shop)
            @php
                $photo = array_key_first($profiles->photos($shop));
                $cover = $photo ? route('marketplace.public.maker.photos.preview', [$shop->id, $photo]) : $profiles->coverImage($shop);
                $selected = !$memberHome->needsChoice && $memberHome->role === 'maker' && $shop->is($memberHome->shop);
            @endphp
            <form action="{{ route('marketplace.public.account.home.save') }}" method="post">@csrf
                <input type="hidden" name="role" value="maker">
                <input type="hidden" name="maker_id" value="{{ $shop->id }}">
                <button class="shop-choice" data-home-choice="maker" data-maker-id="{{ $shop->id }}" aria-pressed="{{ $selected ? 'true' : 'false' }}">
                    @if($cover)
                        <img src="{{ $cover }}" alt="" width="100" height="100" referrerpolicy="no-referrer">
                    @else
                        <span class="shop-monogram" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop->name, 0, 1)) }}</span>
                    @endif
                    <span class="shop-choice-name">
                        <small>Maker{{ $selected ? ' · Current Home' : '' }}</small>
                        <strong>{{ $shop->name }}</strong>
                        @if($shop->city)<span>{{ $shop->city }}</span>@endif
                        @if($shop->status !== 'approved')<span>{{ $shop->status === 'pending' ? 'In review' : ucfirst($shop->status) }}</span>@endif
                    </span>
                    @include('marketplace.partials.maker-glyph', ['glyph' => 'next'])
                </button>
                @if(request()->routeIs('marketplace.public.maker.switch'))
                    <a class="open-once" href="{{ route('marketplace.public.maker.dashboard', $shop->id) }}" aria-label="Open {{ $shop->name }} once">Open once</a>
                @endif
            </form>
        @endforeach
        @foreach($choices as $choice => [$label, $destination, $icon])
            @continue($choice === 'setup' && !$memberHome->setup)
            @continue($choice === 'market' && !$memberHome->organizes)
            @php($selected = !$memberHome->needsChoice && $memberHome->role === ($choice === 'setup' ? 'maker' : $choice))
            <form action="{{ route('marketplace.public.account.home.save') }}" method="post">@csrf
                <input type="hidden" name="role" value="{{ $choice }}">
                <button class="shop-choice" data-home-choice="{{ $choice }}" aria-pressed="{{ $selected ? 'true' : 'false' }}">
                    <span class="shop-monogram">@include('marketplace.partials.maker-glyph', ['glyph' => $icon])</span>
                    <span class="shop-choice-name">
                        <small>{{ $label }}{{ $selected ? ' · Current Home' : '' }}</small>
                        <strong>{{ $destination }}</strong>
                    </span>
                    @include('marketplace.partials.maker-glyph', ['glyph' => 'next'])
                </button>
            </form>
        @endforeach
    </div>
@if($homePicker)
</dialog>
@else
    <nav class="shop-picker-actions" aria-label="Other workspaces">
        <a class="text-link" href="{{ route('marketplace.public.sell', ['start' => $shops->isEmpty() ? 'quick' : 'another']) }}">{{ $shops->isEmpty() ? 'Set up a shop' : 'Add another shop' }}</a>
        <a class="text-link" href="{{ route('marketplace.public.account') }}">My account</a>
    </nav>
</section>
@endif
@endsection
