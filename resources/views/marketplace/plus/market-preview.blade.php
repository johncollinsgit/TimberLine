<div @class(['mplus-photo', 'mplus-local' => isset($previewArea)])>
    <img src="/images/marketplace/welcome/market.webp" alt="" fetchpriority="high">
    <span class="mplus-badge">@include('marketplace.partials.maker-glyph', ['glyph'=>'star']) Maker Plus</span>
    @if(isset($previewArea) && $marketPreview)
        <div class="mplus-dates" data-plus-markets>
            <div class="mplus-area">
                <strong>{{ $previewArea['total'] }} {{ $previewArea['total'] === 1 ? 'market' : 'markets' }} near {{ $previewArea['town'] }}</strong>
                <span>Within {{ $previewArea['radius'] }} miles · Next 4 months</span>
            </div>
            @foreach($marketPreview as $event)
                <a href="{{ route('marketplace.public.markets.show', $event['slug']) }}" class="mplus-date">
                    <span class="mplus-calendar" aria-hidden="true">
                        <span>{{ \Illuminate\Support\Str::between($event['date'], ', ', ' ') }}</span>
                        <strong>{{ \Illuminate\Support\Str::afterLast($event['date'], ' ') }}</strong>
                    </span>
                    <span class="mplus-venue">
                        <strong>{{ $event['name'] }}</strong>
                        <span><span class="sr-only">{{ $event['date'] }}</span><span aria-hidden="true">{{ \Illuminate\Support\Str::before($event['date'], ',') }}</span>@if($event['city']) · {{ $event['city'] }}@endif@if($event['category']) · {{ $event['category'] }}@endif</span>
                        @if($event['deadline'])<span class="mplus-until">Apply by {{ $event['deadline'] }}</span>@endif
                    </span>
                    @include('marketplace.partials.maker-glyph', ['glyph'=>'next'])
                </a>
            @endforeach
        </div>
    @elseif(isset($previewArea))
        <div class="mplus-dates mplus-empty" data-plus-area-empty>
            @if($previewArea['town'])
                <strong>No new matches within {{ $previewArea['radius'] }} miles of {{ $previewArea['town'] }} for the next 4 months.</strong>
            @else
                <strong>We couldn’t match your town to a local market area.</strong>
            @endif
            <a href="{{ route('marketplace.public.markets') }}">Browse all markets</a>
        </div>
    @endif
</div>
