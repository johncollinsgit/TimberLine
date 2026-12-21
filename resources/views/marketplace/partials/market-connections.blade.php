@if($choices['makers']->isNotEmpty() || $choices['markets']->isNotEmpty())
    <section @class(['panel' => !($receiptMode ?? false), 'receipt-extras' => $receiptMode ?? false]) aria-labelledby="mm-keep">
        <h2 id="mm-keep" @class(['sr-only' => $receiptMode ?? false])>From your purchases</h2>
        @unless($receiptMode ?? false)
            <p>Keep a date or follow a maker in your feed. Neither turns on email or texts.</p>
        @endunless
        @foreach($choices['markets'] as $event)
            <form class="inline-actions" method="post" action="{{ route('marketplace.public.market-life.save', $event->id) }}">@csrf
                <a class="text-link" href="{{ route('marketplace.public.markets.show', $event->slug) }}">{{ $event->name }} · {{ $event->dateLabel() }}</a>
                @if($choices['saved']->contains($event->id))
                    <span>Saved</span>
                @else
                    <button class="button compact secondary" aria-label="Save {{ $event->name }}">Save market</button>
                @endif
            </form>
        @endforeach
        @foreach($choices['makers'] as $maker)
            <form class="inline-actions" method="post" action="{{ route('marketplace.public.market-life.follow', $maker->id) }}">@csrf
                <a class="text-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">{{ $maker->name }}</a>
                @if($choices['following']->contains($maker->id))
                    <span>Following</span>
                @else
                    <button class="button compact secondary" aria-label="Follow {{ $maker->name }}">Follow maker</button>
                @endif
            </form>
        @endforeach
        @if($receiptMode ?? false)
            <p class="fine-print">Saves and follows don’t turn on emails or texts.</p>
        @endif
    </section>
@endif
