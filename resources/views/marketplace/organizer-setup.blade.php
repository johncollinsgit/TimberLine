@extends('marketplace.layout')
@section('title', 'Market organizer setup')
@include('marketplace.partials.organizer-style')
@if($change || request('action') === 'propose')
    @push('head') @vite('resources/js/marketplace-map.js') @endpush
@endif

@push('head')
<style>
    #main .organizer-setup.page-shell{width:min(100%,48rem);max-width:48rem;margin-inline:auto;padding-inline:clamp(16px,4vw,28px)}
    .organizer-setup-title{display:flex;align-items:center;justify-content:space-between;gap:12px}
    .organizer-setup-title a{display:inline-flex;align-items:center;min-height:44px}
    .organizer-setup-title img{width:clamp(74px,21vw,160px);height:62px;object-fit:cover;border-radius:10px;flex:none}
    .organizer-setup .desk-tabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0;margin-bottom:12px}
    .organizer-setup .desk-tabs a{justify-content:center;text-align:center;line-height:1.2}
    .organizer-setup .panel{margin:0;padding:clamp(12px,3vw,22px)}
    .organizer-setup .claim-search{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:end;gap:8px}
    .organizer-setup .claim-search label,.organizer-setup .claim-search .button{margin:0}
    #main .organizer-setup .button{border-radius:24px;min-height:46px;padding:10px 16px;display:inline-flex;justify-content:center;align-items:center}
    #main .organizer-setup .claim-search :is(input,button){min-height:48px;margin:0}
    #main .organizer-setup .claim-search{margin-block:8px 12px}
    #main .organizer-setup .panel:has(.claim-search)>.button{width:100%;margin-top:10px}
    #main .organizer-setup .claim-choice{position:relative;padding-right:28px}
    #main .organizer-setup .claim-choice::after{content:"";position:absolute;right:8px;top:calc(50% - 6px);width:10px;height:10px;border:solid currentColor;border-width:2px 2px 0 0;transform:rotate(45deg)}
    .organizer-setup ul.request-rows{list-style:none;margin:4px 0 0;padding:0}
    .organizer-setup .request-rows>li+li{border-top:1px solid var(--line)}
    .organizer-setup .claim-choice{display:flex;flex-direction:column;gap:3px;padding:10px 2px;color:var(--leaf);text-decoration:none;min-height:44px}
    .organizer-setup .claim-choice:hover strong,.organizer-setup .claim-choice:focus-visible strong{text-decoration:underline;text-underline-offset:3px}
    .organizer-setup .claim-choice small,.organizer-setup .request-rows small{color:var(--muted);font-size:.91rem}
    .organizer-setup .chosen-market{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:2px 8px;padding:10px 12px;border:1px solid var(--line);border-radius:12px;background:#edf2e8}
    .organizer-setup .chosen-market p{grid-column:1/-1;margin:0}
    .organizer-setup .chosen-market .button{grid-column:2;grid-row:1}
    .organizer-setup .organizer-requests{display:grid;gap:10px}
    .organizer-setup .request-rows .status-row{padding-block:10px}
    .organizer-setup .status-row .heading-row{gap:6px 10px;flex-wrap:wrap}
    .organizer-setup .request-state{display:inline-block;padding:4px 8px;border-radius:6px;background:#f2ecdf;color:#593f29;font-size:.82rem;line-height:1.4;font-weight:650}
    .organizer-setup .request-state.is-approved{background:#e3eddf;color:#294430}
    .organizer-setup .status-row p{margin-bottom:4px}
    .organizer-setup .status-row .button{margin-top:4px}
    @media(max-width:360px){#main .organizer-setup .chosen-market .button{padding-inline:8px}.organizer-setup .desk-tabs a{font-size:.85rem}}
</style>
@endpush
@section('content')
<div class="page-shell organizer-setup event-desk">
    <header class="organizer-setup-title">
        <div>
            <h1>Market organizer setup</h1>
            <a class="text-link" href="{{ route('marketplace.public.account') }}">Your account</a>
        </div>
        <img src="/images/marketplace/welcome/market.webp" alt="" width="160" height="80">
    </header>
    <nav class="desk-tabs" aria-label="Organizer setup">
        <a href="{{ route('marketplace.public.organizer.setup', ['view' => 'claim']) }}" @if(in_array($setupView, ['claim', 'unlisted'], true)) aria-current="page" @endif>Claim a market</a>
        <a href="{{ route('marketplace.public.organizer.setup', ['action' => 'propose']) }}" @if($setupView === 'propose' && !$change) aria-current="page" @endif>New market</a>
        <a href="{{ route('marketplace.public.organizer.setup', ['view' => 'requests']) }}" @if($setupView === 'requests') aria-current="page" @endif>Your requests</a>
    </nav>
    @if($setupView === 'propose')
        <form class="panel stack" method="post" action="{{ route('marketplace.public.organizer.dates.store') }}">@csrf
            <h2>{{ $change ? 'Edit market & location' : 'Propose a market date' }}</h2>
            @if($change)
                <p>Small corrections go live when you save. Staff review changes to the schedule and moves that affect vendors or pickups.</p>
                <input type="hidden" name="revision" value="{{ old('revision', \App\Services\Marketplace\MarketLocation::version($change)) }}">
            @else
                <p>Start a market or add a date. We review the date and your organizer access separately.</p>
            @endif
            <input type="hidden" name="request_id" value="{{ old('request_id', (string) Str::uuid()) }}">
            @if($change)<input type="hidden" name="market_id" value="{{ $change->id }}">@endif
            <label>Event name<input name="name" maxlength="160" required value="{{ old('name', $change?->name) }}"></label>
            @include('marketplace.partials.market-location', ['event' => $change, 'optionalPin' => ! $change])
            <div class="form-grid">
                <label>Starts<input type="datetime-local" name="starts_at" required value="{{ old('starts_at', $change?->starts_at?->timezone($change->timezone)->format('Y-m-d\TH:i')) }}"></label>
                <label>Ends<input type="datetime-local" name="ends_at" required value="{{ old('ends_at', $change?->ends_at?->timezone($change->timezone)->format('Y-m-d\TH:i')) }}"></label>
            </div>
            @php
                $timeZone = old('timezone', $change?->timezone ?? config('marketplace.timezone'));
                $zones = [
                    'America/New_York' => 'Eastern', 'America/Chicago' => 'Central', 'America/Denver' => 'Mountain',
                    'America/Phoenix' => 'Arizona', 'America/Los_Angeles' => 'Pacific', 'America/Anchorage' => 'Alaska',
                    'Pacific/Honolulu' => 'Hawaii',
                ];
            @endphp
            <label>Time zone
                <select name="timezone" required>
                    <option value="">Choose a time zone</option>
                    @foreach($zones as $value => $label)
                        <option value="{{ $value }}" @selected($timeZone === $value)>{{ $label }}</option>
                    @endforeach
                    <optgroup label="Other time zones">
                        @foreach(array_diff(DateTimeZone::listIdentifiers(), array_keys($zones)) as $value)
                            <option value="{{ $value }}" @selected($timeZone === $value)>{{ str_replace('_', ' ', $value) }}</option>
                        @endforeach
                    </optgroup>
                </select>
            </label>
            @unless($change)
                <details class="desk-box" id="repeat-dates" @if(old('occurrences', 1) > 1) open @endif>
                    <summary>Repeat this market</summary>
                    <div class="form-grid">
                        <label>How often<select name="weeks">
                            @foreach([1 => 'Weekly', 2 => 'Every two weeks', 4 => 'Every four weeks'] as $weeks => $label)
                                <option value="{{ $weeks }}" @selected((int)old('weeks', 1) === $weeks)>{{ $label }}</option>
                            @endforeach
                        </select></label>
                        <label>Total dates, including the first<input type="number" name="occurrences" min="1" max="12" inputmode="numeric" value="{{ old('occurrences', 1) }}"></label>
                    </div>
                    <p id="repeat-preview" aria-live="polite"></p>
                    <p>Each date keeps the same local time and gets its own review and roster.</p>
                </details>
                @push('scripts')
                    <script>
                    (() => {
                        const form = document.getElementById('repeat-dates').closest('form');
                        const preview = document.getElementById('repeat-preview');
                        const format = new Intl.DateTimeFormat('en-US', {weekday:'short',month:'short',day:'numeric',timeZone:'UTC'});
                        function refresh() {
                            const start = new Date(form.elements.starts_at.value.slice(0,10) + 'T00:00:00Z');
                            const count = Math.min(12, Number(form.elements.occurrences.value) || 1);
                            const days = 7 * Number(form.elements.weeks.value);
                            preview.textContent = !Number.isFinite(start.getTime()) ? 'Choose a start date first.' :
                                Array.from({length: count}, (_, i) => format.format(start.getTime() + i * days * 86400000)).join(' · ');
                            document.getElementById('send-dates').textContent = count > 1 ? 'Submit ' + count + ' dates' : 'Send date proposal';
                        }
                        form.addEventListener('input', refresh);
                        refresh();
                    })();
                    </script>
                @endpush
            @endunless
            <label>{{ $change ? 'Notes for staff (optional)' : 'How can we verify you organize this market?' }}<textarea name="context" maxlength="1500" rows="2" @unless($change) required placeholder="Your role and a link to the official event page" @endunless>{{ old('context') }}</textarea></label>
            <button class="button" id="send-dates">{{ $change ? 'Save changes' : 'Send date proposal' }}</button>
        </form>
    @elseif($setupView === 'requests')
        @include('marketplace.partials.organizer-requests')
    @else
        @include('marketplace.partials.organizer-claim')
    @endif
</div>
@endsection
