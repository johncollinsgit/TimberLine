@php
    $today = \Carbon\CarbonImmutable::today('America/New_York');
    $saturday = $today->startOfWeek(\Carbon\CarbonInterface::MONDAY)->addDays(5);
@endphp
<section class="market-stops" data-stop-planner data-listed-at="{{ now()->toIso8601String() }}" aria-label="Weekend planner" hidden>
    <details>
        <summary>Plan my stops <span data-stop-count>0 stops</span></summary>
        <div class="stop-book">
            <nav aria-label="Find weekend markets">
                @foreach([$saturday, $saturday->addDay(), $saturday->addWeek(), $saturday->addWeek()->addDay()] as $date)
                    @continue($date->isBefore($today))
                    <a class="text-link" href="{{ route('marketplace.public.markets', [...request()->only(['q','maker','area','south','north','west','east']), 'day'=>$date->toDateString()]) }}" @if(($filters['day'] ?? '') === $date->toDateString()) aria-current="page" @endif>{{ $date->format('D, M j') }}</a>
                @endforeach
            </nav>
            <p data-no-stops>Choose “Add stop” on a market or map pin, then put the stops in the order you want to visit.</p>
            <ol data-stop-list></ol>
            <div data-stop-actions hidden>
                <div class="stop-tools">
                    <button type="button" class="button compact" data-fit-stops>Map my stops</button>
                    <button type="button" class="button compact secondary" data-share-stops hidden>Share plan</button>
                    <button type="button" class="button compact secondary" data-copy-stops>Copy plan</button>
                    <button type="button" class="button compact secondary" data-save-stops>Download offline guide</button>
                </div>
                <label data-manual-copy hidden>Copy the plan below<textarea readonly rows="7"></textarea></label>
                <p class="fine-print" data-stop-age></p>
            </div>
            <p class="fine-print" data-stop-storage>Saved in this browser. Anyone using this browser can see your stops. Shares include only public market details.</p>
        </div>
    </details>
    <p class="fine-print" role="status" data-stop-status></p>
</section>
