<aside class="od-contact">
    <header>
        @include('marketplace.partials.sales-image', ['photo'=>$seller->avatarUrl(), 'fallback'=>'markets'])
        <div><span class="od-label">Maker</span><strong>{{ $seller->name }}</strong></div>
    </header>
    <a class="od-chat" data-order-chat href="{{ route('marketplace.public.account.order-contact', [$purchaseId,$seller->id]) }}">
        @include('marketplace.partials.maker-glyph',['glyph'=>'audience']) Contact {{ $seller->name }}
        @include('marketplace.partials.maker-glyph',['glyph'=>'next'])
    </a>
    <div class="od-conversation" hidden></div>
</aside>
