@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id])
@section('title', 'Connected store products')
@section('content')
<div class="page-shell">
    <a class="back-link" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}">Maker workspace</a>
    <h1>Connected store products</h1>
    <a class="button" href="{{ route('marketplace.public.bring', $maker->id) }}">Bring your shop</a>
    <a class="button secondary" href="{{ route('marketplace.public.channel.statement', $maker->id) }}">Shopify sales and commissions</a>
    <p>Choose retail variants to show in the shop and on your maker page. Customers can preview and save your products. Enable Shopify checkout to receive paid orders in your connected store.</p>
    @if(session('status'))<p role="status" class="notice">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @foreach($direct as $connection)
    <section class="panel"><h2>Shopify sales channel</h2>
        <p>{{ $connection->payload['domain'] }} is connected. Publish products to the channel in Shopify, then choose what to share in Bring your shop. Product details and availability update automatically.</p>
        <a class="button" href="https://admin.shopify.com/store/{{ Str::before($connection->payload['domain'], '.') }}/products">Manage products in Shopify</a>
        <a class="text-link" href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'products']) }}">View my maker shop</a>
        @if(config('evergrove_channel.paid_enabled'))
            <a class="text-link" href="https://admin.shopify.com/store/{{ Str::before($connection->payload['domain'], '.') }}/charges/markets-makers/pricing_plans">Review marketplace billing in Shopify</a>
        @else
            <p>Shoppers can discover your products. Paid checkout opens after marketplace commission billing is verified.</p>
        @endif
    </section>
    @endforeach
    @if($direct->isEmpty() && app(\App\Services\Marketplace\EvergroveChannelInstallation::class)->enabled())
        <section class="panel"><h2>Shopify sales channel</h2>
            <p>Connect the Markets &amp; Makers channel to receive orders in Shopify. You choose which products customers can buy.</p>
            @if(!$maker->tenant_id)<p>Open Markets &amp; Makers under Sales channels in your Shopify admin and choose Connect my maker profile.</p>@else
            <form method="post" action="{{ route('marketplace.public.channel.prepare', $maker->id) }}">@csrf
                <label class="check"><input type="checkbox" name="connect" value="1" required> Connect this maker profile to my retail Shopify store.</label>
                <button class="button">Connect Shopify</button>
            </form>@endif
        </section>
    @endif
    <section class="panel"><h2>Shared variants</h2>
        @php($policy = \App\Services\Marketplace\PilotPolicy::current())
        @php($prices = \App\Services\Marketplace\MarketplaceRates::labels($policy))
        @forelse($selected as $item)
            <form method="post" action="{{ route('marketplace.public.selected-catalog.remove', [$maker->id, $item->id]) }}">@csrf @method('DELETE')
                <p><strong>{{ $item->title ?: 'Variant '.$item->variant_id }}</strong> {{ $item->snapshot['option'] ?? '' }}
                    · {{ $item->visible && $item->checked_at?->greaterThanOrEqualTo(now()->subHour()) ? 'Shared' : ($item->channel_installation_id && $item->snapshot && !$item->visible ? 'Private' : 'Awaiting source confirmation') }}</p>
                @if(!$item->channel_installation_id)<button class="button compact secondary">Remove variant</button>@endif
            </form>
            @if((!$item->channel_installation_id || config('evergrove_channel.paid_enabled')) && in_array($item->shop_domain, $enabledShops, true) && $item->visible && $item->checked_at?->greaterThanOrEqualTo(now()->subHour()))
                <form method="post" action="{{ route('marketplace.public.selected-catalog.fulfillment', [$maker->id, $item->id]) }}">@csrf
                    <input type="hidden" name="terms" value="{{ \App\Services\Marketplace\StoreOrderChannels::terms($policy) }}">
                    <label class="check"><input type="checkbox" name="accept" value="1" required>Accept the Shopify checkout terms for this variant. Shopify pays my store and charges its payment processing fees. I owe Markets &amp; Makers {{ $prices['standard'] }} of net merchandise ({{ $prices['retail'] }} with a verified Retail benefit). No per-item fee. Refunded merchandise reduces the commission. No additional marketplace processing charge applies.</label>
                    <button class="button secondary">Enable Shopify checkout</button>
                </form>
            @endif
        @empty <p>You haven’t shared any store variants.</p>
        @endforelse
        {{ $selected->links() }}
        @if($selected->total() && $direct->isEmpty())
            <form method="post" action="{{ route('marketplace.public.selected-catalog.updates', $maker->id) }}">@csrf
                <label class="check"><input type="checkbox" name="updates" value="1" required>Allow this Shopify store to notify Markets &amp; Makers when product or stock details change.</label>
                <button class="button compact secondary">Enable or verify updates</button>
            </form>
        @endif
    </section>
    @if($direct->isEmpty() || $page)<section class="panel"><h2>Choose from Shopify</h2>
        @if($state)<p>{{ $state }}</p>@endif
        @if($page)
            @forelse($page['variants'] as $variant)
                <form method="post" action="{{ route('marketplace.public.selected-catalog.select', $maker->id) }}">@csrf
                    <input type="hidden" name="variant" value="{{ $variant['legacyResourceId'] }}">
                    <label class="check"><input type="checkbox" name="share" value="1" required>Share {{ $variant['product']['title'] }} · {{ $variant['title'] }} with current photo, price and availability.</label>
                    <button class="button compact">Share variant</button>
                </form>
            @empty <p>No published variants on this page.</p>
            @endforelse
            @if($page['next'])<a class="text-link" href="{{ route('marketplace.public.selected-catalog', ['id'=>$maker->id, 'after'=>$page['next']]) }}">Next variants</a>@endif
        @endif
    </section>@endif
</div>
@endsection
