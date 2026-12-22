@php
    $snapshot = $checkout->snapshot;
    $lines = !empty($snapshot['lines']) ? $snapshot['lines'] : [$snapshot];
    $store = $snapshot['maker'] ?? 'Shopify store';
    $receipt = $checkout->provider_cart['receipt'] ?? null;
    $expired = !$receipt && !$checkout->paid_at && !$checkout->provider_order_gid && $checkout->expires_at?->isPast();
    $status = $receipt ? str($receipt['payment'] ?? $checkout->status)->replace('_', ' ')->lower()->ucfirst() : ($expired ? 'Link expired' : 'Awaiting payment confirmation');
    $gross = $receipt['gross_cents'] ?? null;
    $refund = $receipt['refund_cents'] ?? 0;
    $balance = is_int($gross) && $refund >= 0 && $refund <= $gross ? $gross - $refund : null;
    $date = ($checkout->paid_at ?? $checkout->created_at)?->setTimezone('America/New_York')->format('M j, Y');
    $title = isset($receipt['number']) ? 'Order '.$receipt['number'] : ($receipt ? 'Shopify order' : 'Shopify checkout');
    $url = route('marketplace.public.channel.receipt', $checkout->uuid);
@endphp
@if($detail)
    <header>
        <div><h1>{{ $title }}</h1><small>{{ $date }}</small></div>
        <a class="button secondary" href="{{ route('marketplace.public.channel.receipts') }}">All receipts</a>
    </header>
    <section class="sr-card">
        <div class="sr-row">
            <div class="sr-shop">
                @if($maker)@include('marketplace.partials.craft-avatar')@endif
                <h2>{{ $store }}</h2>
            </div>
            @if($receipt['test'] ?? false)<span class="sr-test">Test order</span>@endif
        </div>
        <div class="sr-row">
            <span @class(['sr-state','sr-wait'=>!$receipt])>{{ $status }}</span>
            @if(!empty($receipt['fulfillment']))<small>{{ str($receipt['fulfillment'])->replace('_', ' ')->lower()->ucfirst() }}</small>@endif
        </div>
        @if($refund > 0)<small>Original items</small>@endif
        @foreach($lines as $line)
            <div class="sr-row sr-line">
                <div>
                    <strong>{{ $line['title'] ?? 'Store item' }}</strong>
                    @if(filled($line['option'] ?? null) && $line['option'] !== 'Default Title')<small>{{ $line['option'] }}</small>@endif
                </div>
                @isset($line['quantity'])<span>Qty {{ $line['quantity'] }}</span>@endisset
            </div>
        @endforeach
        @if(is_int($gross))
            <div class="sr-total">
                <div class="sr-row"><span>Order total</span><strong>${{ number_format($gross / 100, 2) }}</strong></div>
                @if($refund > 0)
                    <div class="sr-row" role="group" aria-label="Refunded ${{ number_format($refund / 100, 2) }}">Refunded <span>${{ number_format($refund / 100, 2) }}</span></div>
                    @if($balance !== null)<strong class="sr-row">After refund <span>${{ number_format($balance / 100, 2) }}</span></strong>@endif
                @endif
            </div>
        @endif
    </section>
    @if($receipt)
        @if($maker)
            <a class="button" href="{{ route('marketplace.public.maker', ['slug'=>$maker->slug, 'section'=>'products']) }}#maker-goods">Shop again at {{ $maker->name }}</a>
        @endif
        <p>For shipping or returns, contact {{ $store }} through your Shopify confirmation email.</p>
    @else
        @unless($errors->has('checkout'))
            <p>Already paid? Check your email or refresh the status before trying again.</p>
        @endunless
        @if($canResume)
            <form method="post" action="{{ route('marketplace.public.channel.resume', $checkout->uuid) }}">
                @csrf
                <button class="button" type="submit">Return to Shopify checkout</button>
            </form>
        @endif
        <a class="button{{ $canResume ? ' secondary' : '' }}" href="{{ $url }}">Check status</a>
        @unless($canResume)<a class="button secondary" href="{{ route('marketplace.public.cart') }}">Back to bag</a>@endunless
    @endif
@else
    <a class="sr-card sr-link" href="{{ $url }}">
        <div class="sr-row">
            <div><strong>{{ $store }}</strong><small>{{ $title }} · {{ $date }}</small></div>
            @if($receipt['test'] ?? false)<span class="sr-test">Test order</span>@endif
        </div>
        <div class="sr-row">
            <span>{{ $lines[0]['title'] ?? 'Store item' }}@if(filled($lines[0]['option'] ?? null) && $lines[0]['option'] !== 'Default Title') · {{ $lines[0]['option'] }}@endif @if(count($lines) > 1) +{{ count($lines) - 1 }} more @endif</span>
            @if($balance !== null)<strong>${{ number_format($balance / 100, 2) }}</strong>@endif
        </div>
        <div class="sr-row">
            <span @class(['sr-state','sr-wait'=>!$receipt])>{{ $status }}</span>
            <span class="button secondary">{{ $receipt ? 'View receipt' : 'View checkout' }}</span>
        </div>
    </a>
@endif
