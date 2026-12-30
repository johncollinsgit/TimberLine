<div @class(['mplus-photo', 'mplus-local' => !empty($marketPreview)])>
    <img src="/images/marketplace/welcome/market.webp" alt="" fetchpriority="high">
    <span class="mplus-badge">@include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Maker Plus</span>
    @if(!empty($marketPreview))
        <div class="mplus-dates" data-plus-markets>
            <strong class="mplus-area">Near {{ $maker->city }}</strong>
            @foreach($marketPreview as $event)
                <div class="mplus-date">
                    <strong>{{ $event['name'] }}</strong>
                    <span>{{ $event['date'] }}@if($event['city']) · {{ $event['city'] }}@endif</span>
                    @if($event['deadline'])<span class="mplus-until">Apply by {{ $event['deadline'] }}</span>@endif
                </div>
            @endforeach
        </div>
    @endif
</div>
