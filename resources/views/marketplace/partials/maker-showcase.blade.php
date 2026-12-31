@php
    $banner = app(\App\Services\Marketplace\ShopWindow::class)->preview($maker)['src'] ?: '/images/marketplace/welcome/blue-ridge.webp';
    $bio = $profile->biography($maker);
@endphp
<section class="maker-showcase" aria-label="Your storefront">
    <a class="maker-showcase-image" href="{{ $shopPreview }}" aria-label="Preview {{ $maker->name }}">
        <img src="{{ $banner }}" alt="" referrerpolicy="no-referrer">
    </a>
    <div>
        <span class="mb-maker-label">{{ $approved ? 'Public shop' : 'Private shop preview' }}</span>
        <h2>{{ $maker->name }}</h2>
        <p>{{ Str::limit($bio['practice'] ?? $maker->story, 120) }}</p>
        <div class="maker-preview-actions">
            <a class="mb-maker-btn outline" href="{{ $shopPreview }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'eye']) {{ $approved ? 'Shopper view' : 'Preview shop' }}</a>
            <a class="mb-maker-btn outline" href="{{ $editUrl }}">Edit profile</a>
            <a class="mb-maker-btn outline" href="{{ route('marketplace.public.maker.guide', $maker->id) }}">Shop launch</a>
        </div>
    </div>
</section>
<div class="maker-identity-links">
    <a href="{{ route('marketplace.public.social.hub').'#preferences' }}">@include('marketplace.partials.maker-glyph', ['glyph'=>'customers']) Personal profile</a>
    <button data-welcome-replay type="button" hidden>Replay welcome</button>
</div>
