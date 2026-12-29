@php
    $estimate = $rateService->productEstimate($maker, $editing);
    $fees = $estimate['fees'] ?? null;
    $money = fn ($amount, $deduct = false) => $amount === null ? '—' : (($deduct && $amount ? '−' : '').'$'.number_format($amount / 100, 2));
@endphp
<section class="pe-price" aria-label="Pricing">
    <label>Price ($)<input type="number" inputmode="decimal" name="price" value="{{ $value('price', $editing && (!$privateDraft || $editing->price_cents) ? number_format($editing->price_cents/100, 2, '.', '') : '') }}" required min="0.01" step="0.01" max="99999.99" placeholder="32.00"></label>
    @if($estimate)
        <div data-price-quote data-commission="{{ $estimate['marketplace_bps'] }}" data-fixed="{{ $estimate['marketplace_fixed'] }}"
            data-card="{{ $estimate['processing_bps'] }}" data-order="{{ $estimate['processing_fixed'] }}">
            <dl>
                <div><dt>Marketplace fee <small>{{ $estimate['commission'] }}</small></dt><dd data-platform-fee>{{ $money($fees['marketplace_cents'] ?? null, true) }}</dd></div>
                <div><dt>Card processing <small>{{ $estimate['processing'] ?? 'No separate fee' }}</small></dt><dd data-card-fee>{{ $money($fees['processing_cents'] ?? null, true) }}</dd></div>
                <div class="pe-net"><dt>Estimated payout</dt><dd aria-live="polite" data-maker-net>{{ $money($fees['maker_cents'] ?? null) }}</dd></div>
            </dl>
            <p class="pe-warning" role="alert" data-price-warning @if(!$editing?->price_cents || $fees) hidden @endif>Raise the price to cover the fees.</p>
            <p>One item, before shipping and tax.@if($estimate['processing_fixed']) The flat fee applies once per order.@endif</p>
        </div>
    @else
        <a href="?tab=agreements">Review selling terms for your rate</a>
    @endif
</section>
