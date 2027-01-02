@php
    $datePolicy = app(\App\Services\Marketplace\MarketSeries::class)->settings($event);
    $update = ($weatherInHeader ?? false) ? null : app(\App\Services\Marketplace\MarketWeather::class)->latest($event);
@endphp
<section class="panel stack" aria-label="Market questions and weather">
    @if($update && !$event->hasCancellationNotice)
        <p class="notice"><strong>Weather update</strong> {{ $update->payload['body'] }}</p>
    @endif
    @if(filled($datePolicy['weather']))
        <p class="preserve-lines"><strong>Weather policy</strong> {{ $datePolicy['weather'] }}</p>
    @endif
    <a class="button secondary compact" href="{{ route('marketplace.public.market.questions', [$event->id, 'public']) }}">Market Q&amp;A</a>
</section>
