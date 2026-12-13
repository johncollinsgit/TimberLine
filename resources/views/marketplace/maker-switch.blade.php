@extends('marketplace.layout')
@section('title', 'Choose your shop')
@section('content')
@inject('profiles', 'App\Services\Marketplace\MakerProfile')
<section class="page-shell shop-picker" aria-labelledby="choose-shop">
    <h1 id="choose-shop">Choose your shop</h1>
    <p>Next time you sign in as a maker, we’ll open the shop you used last.</p>
    <div class="shop-picker-list">
        @foreach($shops as $shop)
            @php
                $photo = array_key_first($profiles->photos($shop));
                $cover = $photo ? route('marketplace.public.maker.photos.preview', [$shop->id, $photo]) : $profiles->coverImage($shop);
            @endphp
            <a class="shop-choice" href="{{ route('marketplace.public.maker.dashboard', $shop->id) }}">
                @if($cover)
                    <img src="{{ $cover }}" alt="" width="100" height="100" referrerpolicy="no-referrer">
                @else
                    <span class="shop-monogram" aria-hidden="true">{{ mb_strtoupper(mb_substr($shop->name, 0, 1)) }}</span>
                @endif
                <span class="shop-choice-name">
                    @if($shop->is($lastShop))<small>Last opened</small>@endif
                    <strong>{{ $shop->name }}</strong>
                    @if($shop->city)<span>{{ $shop->city }}</span>@endif
                    @if($shop->status !== 'approved')<span>{{ $shop->status === 'pending' ? 'In review' : ucfirst($shop->status) }}</span>@endif
                </span>
                <svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m9 6 6 6-6 6"/></svg>
            </a>
        @endforeach
    </div>
    <nav class="shop-picker-actions" aria-label="Other workspaces">
        <a class="text-link" href="{{ route('marketplace.public.sell') }}">Add another shop</a>
        <a class="text-link" href="{{ route('marketplace.public.account') }}">My account</a>
    </nav>
</section>
@endsection
