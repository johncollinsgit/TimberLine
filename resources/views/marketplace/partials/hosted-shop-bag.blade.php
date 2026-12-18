@foreach($shopGroups as $key => $shop)
    <section class="panel hosted">
        <h2>{{ $shop['maker'] }}</h2>
        <p>Separate checkout · This shop handles delivery and returns.</p>
        @foreach($shop['lines'] as $line)
            <div class="cart-line">
                <div><strong>{{ $line['title'] }}</strong> @if(filled($line['option']) && $line['option'] !== 'Default Title') · {{ $line['option'] }} @endif · Qty {{ $line['quantity'] }}
                    @if($line['unit_cents'] !== null)<span> · &#36;{{ number_format($line['unit_cents']/100, 2) }} each</span>@endif
                    @unless($line['available'])<p>This item is unavailable. Remove it to continue.</p>@endunless
                </div>
                @unless($shop['opened'])
                <form method="post" action="{{ route('marketplace.public.channel.bag.remove') }}">@csrf
                    <input type="hidden" name="group" value="{{ $key }}">
                    <input type="hidden" name="selection" value="{{ $line['id'] }}">
                    <button class="text-button" aria-label="Remove {{ $line['title'] }}">Remove</button>
                </form>
                @endunless
            </div>
        @endforeach
        @if($shop['ready'])<p>Items subtotal <strong>&#36;{{ number_format($shop['subtotal']/100, 2) }}</strong></p>@endif
        @if($shop['opened'])
            <p>Your checkout is open at this shop. Its receipt will update here after the shop confirms payment.</p>
            <a class="button" href="{{ route('marketplace.public.channel.receipt', $shop['key']) }}">View {{ $shop['maker'] }} checkout</a>
            <form method="post" action="{{ route('marketplace.public.channel.bag.move') }}">@csrf
                <input type="hidden" name="group" value="{{ $key }}"><input type="hidden" name="key" value="{{ $shop['key'] }}">
                <button class="text-button">Move this checkout to store receipts</button>
            </form>
        @else
        <form method="post" action="{{ route('marketplace.public.channel.bag.checkout') }}" @class(['hosted-pay-options' => $shop['shop_pay']])>@csrf
            <input type="hidden" name="group" value="{{ $key }}">
            <input type="hidden" name="key" value="{{ $shop['key'] }}">
            @if($shop['shop_pay'])
                @include('marketplace.partials.hosted-shop-pay')
                <button class="hosted-pay-other" aria-label="Other payment methods at {{ $shop['maker'] }}">Other payment methods</button>
            @else
                <button class="button" @disabled(!$shop['ready'])>Check out with {{ $shop['maker'] }}</button>
            @endif
        </form>
        @endif
    </section>
@endforeach
