@extends('marketplace.layout')
@section('title', 'Seller fees')
@section('content')
<div class="page-shell fee-guide">
    <header class="fee-intro">
        <div>
            <a class="back-link" href="{{ route('marketplace.public.sell') }}">Sell with us</a>
            <h1>Seller fees</h1>
            <p>List your handmade goods for free. When a shopper buys through Markets &amp; Makers checkout, you pay fees on the merchandise sold.</p>
            <a class="button" href="#fee-calculator">Estimate your earnings</a>
        </div>
        <img src="/images/marketplace/categories/art-prints.jpg" alt="Hands inking a handmade print" width="620" height="520" loading="eager">
    </header>

    <section aria-labelledby="schedule-title">
        <h2 id="schedule-title">When shoppers pay Markets &amp; Makers</h2>
        <dl class="fee-schedule">
            <div><dt>Marketplace fee</dt><dd><strong>6.5%</strong> of merchandise sales. Verified Everbranch Retail makers pay <b>5%</b>.</dd></div>
            <div><dt>Payment processing</dt><dd><strong>3% + 25¢</strong> per order. The fixed 25¢ applies once, even when several items sell.</dd></div>
            <div><dt>Sold-item fee</dt><dd><strong>20¢</strong> for each unit sold. Listing an item costs $0.</dd></div>
        </dl>
        <p>We calculate these fees on merchandise before marketplace-funded discounts. Shipping and sales tax are excluded.</p>
    </section>

    <section aria-labelledby="shopify-fees">
        <h2 id="shopify-fees">When shoppers pay your Shopify store</h2>
        <p>With a connected Markets &amp; Makers channel and accepted terms, shoppers choose a product here and open your Shopify checkout with that item already in their bag. Your store receives the payment and handles fulfillment and returns.</p>
        <p>We record the sale when Shopify confirms payment. Our fee is 6.5% of eligible merchandise, or 5% for verified Retail makers, plus 20¢ per unit sold. Your own processor charges its usual rate. For one $30 item, the marketplace fee and sold-item fee total $2.15 at the standard rate or $1.70 with verified Retail.</p>
        <p>Shoppers can save a product marked Preview. An ordinary shop referral carries no marketplace sale fee. A custom quote with an affiliate agreement uses that maker’s separate terms.</p>
    </section>

    <section id="fee-calculator" class="fee-calculator" aria-labelledby="calculator-title">
        <div>
            <h2 id="calculator-title">Calculate your earnings</h2>
            <p>Estimate a Markets &amp; Makers checkout order of identical items at the same price, including payment processing.</p>
            <form method="get" action="{{ route('marketplace.public.fees') }}#fee-calculator">
                <div class="fee-inputs">
                    <label>Item price (USD)
                        <input name="price" type="text" inputmode="decimal" maxlength="10" required value="{{ is_scalar($input['price']) ? $input['price'] : '' }}"
                            @if($issues->has('price')) aria-invalid="true" aria-describedby="price-error" @endif>
                        @if($issues->has('price'))<span class="fee-error" id="price-error">{{ $issues->first('price') }}</span>@endif
                    </label>
                    <label>Quantity
                        <input name="quantity" type="number" inputmode="numeric" min="1" max="99" required value="{{ is_scalar($input['quantity']) ? $input['quantity'] : '' }}"
                            @if($issues->has('quantity')) aria-invalid="true" aria-describedby="quantity-error" @endif>
                        @if($issues->has('quantity'))<span class="fee-error" id="quantity-error">{{ $issues->first('quantity') }}</span>@endif
                    </label>
                </div>
                <label>Marketplace rate
                    <select name="plan" @if($issues->has('plan')) aria-invalid="true" aria-describedby="plan-error" @endif>
                        <option value="standard" @selected($input['plan'] === 'standard')>Standard · 6.5%</option>
                        <option value="retail" @selected($input['plan'] === 'retail')>Verified Everbranch Retail · 5%</option>
                    </select>
                    @if($issues->has('plan'))<span class="fee-error" id="plan-error">Choose one of the marketplace rates.</span>@endif
                </label>
                <button class="button" type="submit">Calculate</button>
            </form>
        </div>
        <div class="fee-receipt">
            <h3>Your estimate</h3>
            @if($estimate !== null)
                <dl>
                    <div><dt>Merchandise subtotal</dt><dd>${{ number_format($subtotal / 100, 2) }}</dd></div>
                    <div><dt>Marketplace fee</dt><dd>−${{ number_format($estimate['marketplace_cents'] / 100, 2) }}</dd></div>
                    <div><dt>Payment processing</dt><dd>−${{ number_format($estimate['processing_cents'] / 100, 2) }}</dd></div>
                    <div><dt>Sold-item fee</dt><dd>−${{ number_format($estimate['sold_item_cents'] / 100, 2) }}</dd></div>
                    <div class="fee-net"><dt>You keep</dt><dd>${{ number_format($estimate['maker_cents'] / 100, 2) }}</dd></div>
                </dl>
            @else
                <p role="alert">Check the highlighted fields to calculate your earnings.</p>
            @endif
        </div>
    </section>

    <section class="fee-examples" aria-labelledby="example-title">
        <h2 id="example-title">Selling a $30 item</h2>
        <table>
            <caption>Maker earnings after fees</caption>
            <thead><tr><th scope="col">Order</th><th scope="col">Standard</th><th scope="col">Verified Retail</th></tr></thead>
            <tbody>
                @foreach($examples as $units => $earnings)
                    <tr><th scope="row">{{ $units === 1 ? '1 item' : '2 items' }} · ${{ $units * 30 }}</th>
                        <td>${{ number_format($earnings['standard'] / 100, 2) }}</td><td>${{ number_format($earnings['retail'] / 100, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p>Your accepted maker or listing agreement governs any negotiated fees. The calculator uses the published rates above.</p>
        <p>Advertising is optional and priced separately. <a class="text-link" href="{{ route('marketplace.public.advertising') }}">Explore advertising</a></p>
    </section>
    @include('marketplace.partials.everbranch-deal')
</div>
@endsection
