@php($date = $opportunity['market'])
<article class="op-row" id="opportunity-{{ $date->id }}">
    <img class="op-cover" alt="" loading="lazy" src="{{ $opportunity['cover']['src'] }}" width="132" height="122" referrerpolicy="no-referrer">
    <div class="op-head">
        <a class="op-name" href="{{ route('marketplace.public.markets.show', $date->slug) }}">{{ $date->name }}</a>
        <p>{{ $date->dateLabel() }} @if($opportunity['miles'] !== null) <span class="op-miles">· ~{{ number_format($opportunity['miles']) }} mi</span> @endif</p>
        <p class="op-address">{{ $date->address }}</p>
    </div>
    <div class="op-body">
        @if(filled($opportunity['cost']))
            <p class="op-price">{{ $opportunity['cost'] }}</p>
        @endif
        @if($opportunity['closed'] && ! $opportunity['official'])
            <p>Applications closed</p>
        @endif
        @foreach($opportunity['dates'] as $kind => $limit)
            <p class="op-when">
                {{ $kind === 'opens' ? 'Applications open' : 'Apply by' }}
                <time datetime="{{ $limit['allDay'] ? $limit['at']->toDateString() : $limit['at']->toIso8601String() }}">{{ $limit['at']->format($limit['allDay'] ? 'M j, Y' : 'M j, Y · g:i a T') }}</time>
                @if($limit['urgent'])<strong>{{ $limit['urgent'] }}</strong>@endif
            </p>
        @endforeach
        @if($opportunity['categories'] || ($opportunity['note'] && !$opportunity['closed']))
            <p class="op-type">{{ implode(' · ', array_filter([implode(' · ', $opportunity['categories']), !$opportunity['closed'] ? $opportunity['note'] : null])) }}</p>
        @endif
        @if(session('planner_updated') === $date->id && $opportunity['stage'])
            <p class="op-saved" role="status">✓ {{ \App\Services\Marketplace\MakerPlusPlanner::STAGES[$opportunity['stage']] }} in your tracker</p>
        @endif
    </div>
    <div class="op-links">
        @if(! $opportunity['closed'] || $opportunity['official'])
            <a class="op-chip" href="{{ $opportunity['url'] }}" @if($opportunity['external']) target="_blank" rel="noopener noreferrer" @endif>
                {{ $opportunity['label'] }}
                @if($opportunity['external'])
                    <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 18 18 6M7 6h11v11"/></svg>
                @endif
            </a>
        @endif
        @if($opportunity['dates'])
            <a class="op-chip" href="{{ route('marketplace.public.plus.planner.calendar', [$maker->id, $date->id, 'revision' => $opportunity['revision']]) }}" download title="Add to calendar" aria-label="Add to calendar for {{ $date->name }}">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" fill="none" stroke-width="1.8" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4m8-4v4M3 10h18m-9 3v5m-2.5-2.5h5"/></svg><span>Calendar</span>
            </a>
        @endif
        @if(isset($noteDates[$date->id]))
            @include('marketplace.plus.notes-link', ['noteEvent'=>$date, 'unlocked'=>true])
        @endif
    </div>
    @if($opportunity['official'])
        <strong class="op-official">{{ $opportunity['official'] }}</strong>
    @else
        <form method="post" class="op-stage {{ $opportunity['stage'] ? 'op-edit' : 'op-save' }}" action="{{ route('marketplace.public.plus.planner.track', [$maker->id, $date->id]) }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $opportunity['revision'] }}">
            @if(! $opportunity['stage'])
                <button class="op-bookmark" aria-label="Save to tracker · {{ $date->name }}" title="Save to tracker" name="stage" value="saved">
                    <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"><path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4.5L5 21V4a1 1 0 0 1 1-1Z"/></svg>
                    Save
                </button>
            @elseif($opportunity['external'])
                <select aria-label="Private status for {{ $date->name }}, {{ $date->dateLabel() }}" name="stage">
                    @foreach(\App\Services\Marketplace\MakerPlusPlanner::STAGES as $value => $label)
                        <option value="{{ $value }}" @selected($opportunity['stage'] === $value)>{{ $label }}</option>
                    @endforeach
                    <option value="remove">Remove</option>
                </select>
                <button class="button compact secondary">Update</button>
            @else
                <strong>Saved</strong>
                <button class="button compact secondary" name="stage" value="remove">Remove</button>
            @endif
        </form>
    @endif
</article>
