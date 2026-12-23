@once
<style>
    .mm-thread-items{display:grid;gap:6px;min-width:0;margin:8px 0;overflow-wrap:anywhere}
    .mm-thread-items .mm-thread-item{display:flex;align-items:center;gap:11px;padding:9px;min-width:0;min-height:48px;background:#fffefa;color:#183e30;border:1px solid #dbe5dc;border-radius:13px;text-align:left;text-decoration:none;font-size:.96rem;line-height:1.3}
    .mm-thread-items a.mm-thread-item:is(:hover,:focus-visible){border-color:#297455;outline-offset:3px}
    .mm-thread-items .mm-thread-image{display:block;flex:none;width:clamp(42px,14vw,62px);height:clamp(42px,14vw,62px);object-fit:cover;border-radius:9px;background:#f2f3e9}
    .mm-thread-items .mm-thread-image.is-mark{object-fit:contain;padding:6px;box-sizing:border-box}
    .mm-thread-items .mm-thread-details{display:grid;gap:2px;min-width:0;color:inherit}
    .mm-thread-items .mm-thread-meta{text-wrap:balance;color:#4a6255;font-size:.875rem;line-height:1.35;font-variant-numeric:tabular-nums}
    @media(max-width:380px){
        .mm-chat .mm-thread-items .mm-thread-meta>span:first-child{display:block}
        .mm-chat .mm-price-divider{display:none}
    }
    .mm-thread-items .mm-thread-link{display:block;color:#146348;font-size:.88rem;font-weight:700;text-decoration:underline;text-underline-offset:.18em}
    .mm-thread-items .mm-thread-item strong{font-size:1em;color:inherit;line-height:1.25}
    .mm-thread-items .mm-thread-price{font-weight:700;color:#183e30}
    .mm-thread-items summary{min-height:44px;padding:11px 0;font-weight:600;color:#146348;cursor:pointer}
    .mm-thread-items details .mm-thread-item+.mm-thread-item{margin-top:6px}
</style>
@endonce
<div class="mm-thread-items">
    @foreach($cards as $card)
        @if($loop->iteration === 2)
            <details><summary>Show {{ $loop->count - 1 }} more {{ Str::plural('item', $loop->count - 1) }}</summary>
        @endif
        @if($card['url'])
            <a class="mm-thread-item" href="{{ $card['url'] }}">
        @else
            <div class="mm-thread-item">
        @endif
            <img @class(['mm-thread-image', 'is-mark'=>!$card['image_url']]) src="{{ $card['image_url'] ?: (($basketPreview ?? false) ? '/images/marketplace/basket/basket.svg' : '/images/marketplace/markets-makers-mark.png') }}" alt="" loading="lazy" width="62" height="62" referrerpolicy="no-referrer">
            <span class="mm-thread-details">
                <strong>{{ $card['title'] }}</strong>
                <span class="mm-thread-meta">
                    @if($card['quantity'])
                        <span>{{ isset($card['refunded']) ? 'Qty' : 'Asking about' }} {{ $card['quantity'] }}</span>
                        @if($card['unit_price_cents'] !== null || $card['line_total_cents'] !== null)<span class="mm-price-divider"> · </span>@endif
                    @endif
                    @if($card['unit_price_cents'] !== null)
                        {{ !empty($card['price_is_from']) ? 'From ' : '' }}&#36;{{ number_format($card['unit_price_cents']/100, 2) }}{{ $card['quantity'] > 1 ? ' each' : '' }}
                    @endif
                    @if($card['line_total_cents'] !== null && ($card['quantity'] > 1 || $card['unit_price_cents'] === null))
                        @if($card['unit_price_cents'] !== null) · @endif
                        <span class="mm-thread-price">&#36;{{ number_format($card['line_total_cents']/100, 2) }} total</span>
                    @endif
                    @if(!empty($card['refunded']))
                        @if($card['quantity']) · @endif{{ $card['refunded'] }} refunded
                    @endif
                </span>
                @if($card['url'])<span class="mm-thread-link">View product</span>@endif
            </span>
        @if($card['url'])</a>@else</div>@endif
        @if($loop->last && !$loop->first)</details>@endif
    @endforeach
</div>
