@if(!empty($history['rows']))
    <section class="past-makers{{ !empty($history['edition']) ? ' past-edition' : '' }}" id="past-makers" aria-labelledby="past-title" data-past-makers>
        <div class="past-heading">
            <h2 id="past-title">Find a past maker</h2>
            <span data-past-count role="status">{{ count($history['rows']) }} {{ Str::plural('maker', count($history['rows'])) }}</span>
        </div>
        @if(!empty($history['edition']))
            <p class="past-event-name">{{ $history['edition'] }} · {{ head($history['dates']) }}</p>
        @endif
        <p class="past-scope">Past listings{{ $history['place'] ? ' at '.$history['place'] : '' }} · Partial records, attendance unverified</p>
        <div class="past-controls" hidden>
            <label>
                <svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                <input type="search" autocomplete="off" aria-label="Search past makers by name or product" placeholder="Maker or product, e.g. pottery">
            </label>
            @if($history['dates'] && empty($history['edition']))
                <select aria-label="Past market date">
                    <option value="">All past dates</option>
                    @foreach($history['dates'] as $day => $dateLabel)
                        <option value="{{ $day }}" @selected($history['selected'] === $day)>{{ $dateLabel }}</option>
                    @endforeach
                </select>
            @endif
        </div>
        <div class="past-grid">
            @foreach($history['rows'] as $key => $pastMaker)
                @php($latest = array_key_first($pastMaker['days']))
                <details id="past-{{ $key }}" class="past-card{{ empty($pastMaker['photo']) ? ' past-compact' : '' }}">
                    <summary>
                        @if(!empty($pastMaker['photo']))
                            <img src="{{ $pastMaker['photo'] }}" alt="" decoding="async" width="240" height="180" loading="lazy">
                        @else
                            <span aria-hidden="true" class="past-initial">{{ Str::upper(Str::substr($pastMaker['name'], 0, 1)) }}</span>
                        @endif
                        <span class="past-caption">
                            <strong>{{ $pastMaker['name'] }}</strong>
                            @if(!empty($pastMaker['sub']))<span>{{ $pastMaker['sub'] }}</span>@endif
                            <small data-past-match>{{ $latest ? $history['dates'][$latest] : '2026 directory' }}@if($latest && $pastMaker['days'][$latest]) · #{{ implode(', #', $pastMaker['days'][$latest]) }}@endif</small>
                        </span>
                    </summary>
                    <div class="past-detail">
                        @if(!empty($pastMaker['detail']))<p>{{ $pastMaker['detail'] }}</p>@endif
                        @if($pastMaker['days'])
                            <div class="past-dates">
                                @foreach($pastMaker['days'] as $day => $numbers)<span data-day="{{ $day }}"@if($numbers) data-booths="{{ implode(',', $numbers) }}"@endif>{{ $history['dates'][$day] }}@if($numbers) · {{ count($numbers) === 1 ? 'Booth' : 'Booths' }} {{ implode(', ', $numbers) }}@endif</span>@endforeach
                            </div>
                        @endif
                        <div class="past-links">
                            @if(!empty($pastMaker['slug']))
                                <a href="{{ route('marketplace.public.maker', $pastMaker['slug']) }}">View maker</a>
                            @elseif(!empty($pastMaker['claim']))
                                <a href="{{ route('marketplace.public.tr.claim', $pastMaker['claim']) }}">Claim listing</a>
                            @endif
                            <button data-past-link type="button" aria-live="polite" hidden>Copy link</button>
                        </div>
                    </div>
                </details>
            @endforeach
        </div>
        <div class="past-none" hidden><p>No past listings match.</p><button type="button">Clear filters</button></div>
        <button class="past-more" type="button" hidden>More past makers</button>
        <a class="past-all" href="{{ route('marketplace.public.markets.past-makers') }}">Search all past markets <span aria-hidden="true">→</span></a>
    </section>
    <script type="module" src="/images/marketplace/basket/past-makers.js?v=2"></script>
@endif
