@php
    $preview = $card['preview_url'] ?? null;
    $live = !empty($card['available']) && !empty($card['href']);
    $deferred = !empty($card['check_on_click']);
    $label = $card['label'] ?? $tag->label;
    $option = $card['variant'] ?? '';
    $action = $deferred ? 'Check availability' : match ($card['lane'] ?? null) {
        'maker_quote' => 'Request a quote',
        'marketplace' => 'View product',
        default => 'Preview product',
    };
@endphp
<div id="watch-product-{{ $tag->id }}" tabindex="-1" data-clip-product>
    @if($live || $deferred || $preview)
        @if(!$live && $preview)
            <a class="clip-shop-row" href="{{ $preview }}">
        @else
            <form method="post" action="{{ route('marketplace.public.watch.shop', [$video->id, $tag->id]) }}">
                @csrf
                <button class="clip-shop-row" type="submit">
        @endif
            @if(!empty($card['image']))
                <img src="{{ $card['image'] }}" alt="" width="56" height="56" loading="lazy">
            @endif
            <span>
                <strong>{{ $label }}</strong>
                @if($option && $option !== 'Default Title')<small>{{ $option }}</small>@endif
                <small>@if(!empty($card['price'])){{ $card['price'] }} · @endif{{ $action }}</small>
            </span>
        @if(!$live && $preview)
            </a>
        @else
                </button>
            </form>
        @endif
        @if(isset($saveActions[$tag->id]))
            @php($saveAction = $saveActions[$tag->id])
            <form method="post" action="{{ $saveAction['url'] }}" class="clip-choice" data-clip-choice>
                @csrf
                <input type="hidden" name="selected" value="{{ $saveAction['active'] ? 0 : 1 }}">
                <button type="submit" aria-pressed="{{ $saveAction['active'] ? 'true' : 'false' }}" data-off="Save privately" data-on="Saved privately">{{ $saveAction['active'] ? 'Saved privately' : 'Save privately' }}</button>
                <small role="status"></small>
            </form>
        @endif
        @if($card['affiliate'] ?? false)
            <small>Markets &amp; Makers may earn a commission. Check for “markets-and-makers” in the referral field on your quote.</small>
        @endif
    @else
        <p>{{ $tag->label }} · Currently unavailable</p>
    @endif
</div>
