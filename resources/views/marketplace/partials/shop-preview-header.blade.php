<header class="mm-profile-header">
    <div class="mm-profile-cover">
        <img src="{{ $cover ?: '/images/marketplace/welcome/blue-ridge.webp' }}" alt="" width="1280" height="360" referrerpolicy="no-referrer">
    </div>
    <div class="mm-profile-identity">
        @if($maker->image_url)
            <img class="mm-profile-avatar" src="{{ $maker->image_url }}" alt="" width="100" height="100" referrerpolicy="no-referrer">
        @else
            <span class="mm-profile-avatar">{{ mb_strtoupper(mb_substr($maker->name, 0, 1)) }}</span>
        @endif
        <div class="mm-profile-name">
            <div class="mm-profile-title"><h1>{{ $maker->name }}</h1></div>
            <p class="mm-profile-location">{{ $bio['location'] ?? $maker->city }}</p>
        </div>
    </div>
</header>
