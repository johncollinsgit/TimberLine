@php($first = $marketPreview[0] ?? null)
<section class="mplus-ready" data-plus-ready aria-labelledby="plan-ready">
    @include('marketplace.plus.tool-icon', ['icon'=>'markets'])
    <div>
        <h2 id="plan-ready">Your planner is ready.</h2>
        @if($first)
            <p>{{ $first['name'] }} · {{ $first['date'] }}@if($first['city']) · {{ $first['city'] }}@endif</p>
            @if($first['deadline'])<span class="mplus-until">Apply by {{ $first['deadline'] }}</span>@endif
        @elseif($showApplications)
            <p>Bring a link or PDF to start your first draft.</p>
        @else
            <p>Find a market and save it to your tracker.</p>
        @endif
        @if($maker->status === 'pending')<small>Your shop is still in review.</small>@endif
    </div>
    @if($first)
        <a class="button" href="#opportunity-{{ $first['id'] }}">View market</a>
    @elseif($showApplications)
        <a class="button" href="{{ route('marketplace.public.assistant.index', $maker->id) }}">Start a draft</a>
    @else
        <a class="button" href="#matches">Find markets</a>
    @endif
</section>
