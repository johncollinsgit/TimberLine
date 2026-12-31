@once
    @push('head')
        <link rel="stylesheet" href="/images/marketplace/shop-window.css?v=1">
    @endpush
@endonce
<div class="shop-window {{ $frame['wide'] ? 'shop-window-wide' : 'shop-window-pair' }}" data-frame-preview
    data-side="{{ $frame['side'] }}" style="--focus:{{ $frame['focus'] }}%;--height:{{ $frame['height'] }}%">
    @if($frame['src'])
        <img src="{{ $frame['src'] }}" alt="" width="1280" height="480" referrerpolicy="no-referrer" fetchpriority="high">
        <span class="shop-shade" aria-hidden="true"></span>
    @endif
    <div class="shop-sign">
        @if(filled($frame['town']) || ($windowPlus ?? false))
            <div class="shop-place">
                @if(filled($frame['town']))
                    <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                    {{ $frame['town'] }}
                @endif
                @includeWhen($windowPlus ?? false, 'marketplace.partials.maker-plus-badge')
            </div>
        @endif
        @if($editor ?? false)
            <strong class="shop-name">{{ $maker->name }}</strong>
        @else
            <h1 class="shop-name">{{ $maker->name }}</h1>
        @endif
        <p data-banner-line>{{ $frame['line'] }}</p>
        @if($shopAction ?? false)<a href="{{ $shopAction }}">{{ $shopLabel ?? 'Browse products' }}</a>@endif
    </div>
</div>
