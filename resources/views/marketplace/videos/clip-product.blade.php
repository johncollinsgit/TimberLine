@php
    $preview = $card['preview_url'] ?? null;
    $live = !empty($card['available']) && !empty($card['href']);
    $deferred = !empty($card['check_on_click']);
    $label = $card['label'] ?? $tag->label;
    $option = $card['variant'] ?? '';
    $destination = match ($card['lane'] ?? null) {
        'marketplace' => $card['href'] ?? null,
        'maker_store' => isset($selections[$tag->id]) ? route('marketplace.public.selected-catalog.visit', $selections[$tag->id]) : null,
        default => null,
    };
    $action = $deferred ? 'Check availability' : match ($card['lane'] ?? null) {
        'maker_quote' => 'Request a quote',
        'marketplace' => 'View product',
        default => 'Preview product',
    };
@endphp
<div id="watch-product-{{ $tag->id }}" tabindex="-1" data-clip-product>
    @if($live || $deferred || $preview)
        <div class="clip-item-info" id="clip-item-{{ $tag->id }}">
            @if(!empty($card['image']))
                <img src="{{ $card['image'] }}" alt="" width="68" height="68" loading="lazy">
            @endif
            <span>
                <strong>{{ $label }}</strong>
                @if($option && $option !== 'Default Title')<small>{{ $option }}</small>@endif
            </span>
            @if(!empty($card['price']))<b>{{ $card['price'] }}</b>@endif
        </div>
        @if(!$live && $preview)
            <a class="clip-shop-row" href="{{ $preview }}" aria-describedby="clip-item-{{ $tag->id }}">{{ $action }}</a>
        @else
            <form method="post" action="{{ route('marketplace.public.watch.shop', [$video->id, $tag->id]) }}"
                @if($destination) data-clip-destination="{{ $destination }}" @endif>
                @csrf
                <button class="clip-shop-row" type="submit" aria-describedby="clip-item-{{ $tag->id }}">{{ $action }}</button>
            </form>
        @endif
        @if(isset($saveActions[$tag->id]))
            @php($saveAction = $saveActions[$tag->id])
            <form method="post" action="{{ $saveAction['url'] }}" class="clip-choice" data-clip-choice
                data-choice-login="{{ route('marketplace.public.account', ['role' => 'customer', 'return_clip' => $video->id.'-shop']) }}">
                @csrf
                <input type="hidden" name="selected" value="{{ $saveAction['active'] ? 0 : 1 }}">
                <button type="submit" aria-describedby="clip-item-{{ $tag->id }}" aria-pressed="{{ $saveAction['active'] ? 'true' : 'false' }}" data-off="Save privately" data-on="Saved privately">{{ $saveAction['active'] ? 'Saved privately' : 'Save privately' }}</button>
                <small role="status"></small>
            </form>
        @endif
        @if($card['affiliate'] ?? false)
            <small>{{ \App\Services\Marketplace\MarketplaceBrand::name() }} may earn a commission. Check for “markets-and-makers” in the referral field on your quote.</small>
        @endif
    @else
        <p>{{ $tag->label }} · Currently unavailable</p>
    @endif
</div>
