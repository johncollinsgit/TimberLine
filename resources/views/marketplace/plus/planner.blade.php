<section id="opportunities" aria-labelledby="op-title">
@if($tool === 'tracker')
    <div class="op-title">
        <h2 id="op-title">Applications</h2>
        <a class="op-chip" href="{{ $workspace }}">Find markets</a>
    </div>
    @if(session('planner_removed'))<p role="status">Removed from your tracker.</p>@endif
    @if($planner['tracking']->isEmpty())
        <p class="op-empty">Save a market to track your application here.</p>
    @else
        <p>Private labels only. Apply and pay with the organizer.</p>
        @foreach($planner['tracking']->take(3) as $opportunity)
            @include('marketplace.plus.planner-row')
        @endforeach
        @if($planner['tracking']->count() > 3)
            <details @if($planner['tracking']->skip(3)->contains('market.id', session('planner_updated'))) open @endif>
                <summary>View {{ $planner['tracking']->count() - 3 }} more in your tracker</summary>
                @foreach($planner['tracking']->skip(3) as $opportunity)
                    @include('marketplace.plus.planner-row')
                @endforeach
            </details>
        @endif
    @endif
@else
    <div class="op-title" id="matches">
        <details class="op-opts" @if($errors->hasAny(['category','zip','radius'])) open @endif>
            <summary>
                <h2 id="op-title">Your matches
                    <span class="op-chip">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M3 7h4m6 0h8M3 17h8m6 0h4"/><circle cx="10" cy="7" r="3"/><circle cx="14" cy="17" r="3"/></svg>
                Filters @if($applied = count(array_filter($planner['filters']))) ({{ $applied }}) @endif
                    </span>
                </h2>
            </summary>
            <form class="op-filters" method="post" action="{{ route('marketplace.public.plus.planner.preferences', $maker->id) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $planner['revision'] }}">
                <label>ZIP code
                    <input name="zip" value="{{ old('zip', $planner['filters']['zip'] ?? '') }}" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" placeholder="ZIP" autocomplete="off">
                </label>
                <label>Distance
                    <select name="radius">
                        <option value="">Any distance</option>
                        @foreach(\App\Services\Marketplace\MakerPlusPlanner::RADII as $radius)
                            <option value="{{ $radius }}" @selected(old('radius', $planner['filters']['radius'] ?? null) == $radius)>{{ $radius }} miles</option>
                        @endforeach
                    </select>
                </label>
                <label>Category
                    <select name="category">
                        <option value="">All categories</option>
                        @foreach($planner['categories'] as $category)
                            <option value="{{ $category }}" @selected(old('category', $planner['filters']['category'] ?? null) === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="button compact">Show markets</button>
            </form>
        </details>
    </div>
    @if($applied)
        <p class="op-pref">{{ implode(' · ', array_filter([$planner['filters']['category'] ?? null, !empty($planner['filters']['radius']) ? $planner['filters']['radius'].' mi' : null, $planner['filters']['zip'] ?? null])) }}</p>
    @endif
    <div class="op-grid">
    @forelse($planner['matches'] as $opportunity)
        @include('marketplace.plus.planner-row')
    @empty
        <p class="op-empty">
            No other matching calls for vendors.
            @if(!empty($planner['filters']['radius']) || !empty($planner['filters']['category']))
                Try a wider radius or choose all categories.
            @else
                <a class="op-chip" href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets']) }}">Browse all events</a>
            @endif
        </p>
    @endforelse
    </div>
    @if($planner['matches']->hasPages())
        <nav class="op-links op-pages" aria-label="Market opportunity pages">
            @if($previous = $planner['matches']->previousPageUrl())
                <a class="text-link" href="{{ $previous }}">Previous</a>
            @endif
            <span>{{ $planner['matches']->firstItem() }}–{{ $planner['matches']->lastItem() }} of {{ $planner['matches']->total() }}</span>
            @if($next = $planner['matches']->nextPageUrl())
                <a class="text-link" href="{{ $next }}">Next matches</a>
            @endif
        </nav>
    @endif
@endif
    @php
        $visibleRows = $tool === 'tracker' ? $planner['tracking'] : $planner['matches']->getCollection();
        $credits = $visibleRows->filter(fn ($row) => filled($row['cover']['credit'] ?? null))->unique('cover.src');
    @endphp
    @if($visibleRows->contains(fn ($row) => !empty($row['dates'])))
        <details class="op-foot">
            <summary>Calendar reminders @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</summary>
            <p>Import the calendar file for alerts 7 days and 48 hours ahead when time allows. Changes won’t sync.</p>
        </details>
    @endif
    @if($credits->isNotEmpty())
        <details class="op-foot">
            <summary>Photo credits @include('marketplace.partials.maker-glyph', ['glyph'=>'down'])</summary>
            @foreach($credits as $item)
                @php($cover = $item['cover'])
                <p>{{ $item['market']->name }} ·
                @if($cover['scope'] === 'craft')
                    Illustrative photo · <a href="{{ $cover['source'] }}" rel="external noreferrer">{{ $cover['credit'] }}</a>
                @else
                    @include('marketplace.partials.event-credit')
                @endif</p>
            @endforeach
        </details>
    @endif
</section>
