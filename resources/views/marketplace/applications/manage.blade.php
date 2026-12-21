@extends('marketplace.layout')
@section('title', 'Applications & booths · '.$market->name)
@include('marketplace.applications.style')
@section('content')
<div class="page-shell mm-call">
    @include('marketplace.partials.organizer-tools', ['deskPage'=>'applications'])
    <h1>{{ $market->name }}</h1>
    <p>{{ $market->dateLabel() }} · {{ $market->address }}</p>
    <nav class="feed-tabs" aria-label="Plan this date">
        <a href="#settings">{{ \App\Models\Marketplace\MarketCall::MODES[$call->mode] }}</a>
        <a href="#review">Applications ({{ $entries->count() }})</a>
        <a href="#booths">Booths ({{ $reserved }} reserved{{ $call->capacity ? ' of '.$call->capacity : '' }})</a>

    </nav>
    @if($editable)
        @php
            $details = $call->details;
        @endphp
        <details class="paper" id="settings" @if(! $call->exists || $errors->any()) open @endif>
            <summary>How makers join this date</summary>
            <p>Each date has its own settings. You can always keep an invitation roster for makers you’ve booked elsewhere. Changing modes keeps earlier submissions and offers.</p>
            <form method="post" class="form-grid" action="{{ route('marketplace.public.applications.configure', $market->id) }}" id="call-settings">
                @csrf
                <input type="hidden" name="revision" value="{{ $call->revision }}">
                <div class="full call-options">
                    @foreach(\App\Models\Marketplace\MarketCall::MODES as $value => $label)
                        <label><input type="radio" name="mode" value="{{ $value }}" @checked(old('mode', $call->mode) === $value)>
                            <span>{{ $label }}<br><small>{{ ['listing' => 'No public signup.', 'external' => 'Link to your own application.', 'invite' => 'Show that spaces are by invitation.', 'hosted' => 'Collect entries and review them here.'][$value] }}</small></span>
                        </label>
                    @endforeach
                </div>
                <label class="full" data-mode="external">Application link<input type="url" name="url" placeholder="https://" maxlength="1000" value="{{ old('url', $details['url'] ?? '') }}"></label>
                <label>Maker capacity (optional)<input type="number" name="capacity" min="1" max="10000" value="{{ old('capacity', $call->capacity) }}"><small>Includes invitations, offers and confirmed shops.</small></label>
                <label data-mode="hosted">Apply by ({{ $market->timezone }})<input type="datetime-local" name="closes_at" value="{{ old('closes_at', $call->closes_at?->timezone($market->timezone)->format('Y-m-d\TH:i')) }}"><small>Leave blank to close at opening time.</small></label>
                <label data-mode="hosted" class="full">Categories, separated by commas<input name="categories" maxlength="500" placeholder="Pottery, Textiles, Jewelry" value="{{ old('categories', $details['categories'] ?? '') }}"><small>Leave blank to let makers describe their category.</small></label>
                @include('marketplace.applications.question-builder')
                <label data-mode="hosted" class="full">Booth fees (optional)<input name="fee" maxlength="180" placeholder="For example, $45 for a 10 × 10 space" value="{{ old('fee', $details['fee'] ?? '') }}"><small>Show the cost up front. Set each offer’s amount in the vendor desk.</small></label>
                <label data-mode="hosted" class="full">Terms and setup instructions<textarea name="terms" rows="4" maxlength="4000">{{ old('terms', $details['terms'] ?? '') }}</textarea></label>
                @if(isset($details['layout_labels']))
                    <a class="text-link full" href="{{ route('marketplace.public.organizer.layout', $market->id) }}">Edit booth map</a>
                @else
                    <label>Rows of booths<input type="number" name="rows" min="1" max="26" value="{{ old('rows', $details['rows'] ?? 4) }}"></label>
                    <label>Booths in each row<input type="number" name="columns" min="1" max="30" value="{{ old('columns', $details['columns'] ?? 6) }}"></label>
                @endif
                <div class="full inline-actions"><button class="button compact">Save this date</button>
                    @if($market->status === 'published' && $call->mode === 'hosted')<a class="text-link" href="{{ route('marketplace.public.applications.apply', $market->id) }}">View maker application</a>@endif
                </div>
            </form>
        </details>
    @endif
    <section class="paper" id="review">
        <h2>Maker applications</h2>
        @if($entries->isNotEmpty())
            <p>Highest scores first. Makers see your decision and message. Scores and notes stay private.</p>
            <div class="form-grid">
                <label>Status<select id="call-state"><option value="">All applications</option>
                    @foreach($entries->pluck('status')->unique() as $state)<option value="{{ $state }}">{{ ucfirst($state) }} ({{ $entries->where('status', $state)->count() }})</option>@endforeach
                </select></label>
                <label>Find a shop or category<input type="search" id="call-search" placeholder="Maker name or category"></label>
            </div>
            <p id="call-empty" role="status" hidden>No applications match those filters.</p>
        @endif
        @forelse($entries as $entry)
            @php
                $shop = $entry->maker;
                $response = $entry->submission;
                $mine = $owned->contains($entry->maker_id) || $response['identity_id'] === $identity->id;
                $reviewable = in_array($entry->status, \App\Models\Marketplace\MakerApplication::REVIEWABLE, true);
                $review = $entry->reviews[$identity->id] ?? [];
            @endphp
            <details class="call-line" data-state="{{ $entry->status }}" data-shop="{{ $shop->name }} {{ $response['category'] }}">
                <summary>{{ $shop->name }} · {{ $response['category'] }} · {{ ucfirst($entry->status) }} @if(! $mine && $entry->score()) · {{ number_format($entry->score(), 1) }}/5 @endif</summary>
                @if($mine)
                    <p>Another organizer must review your shop.</p>
                @else
                    @if($shop->status === 'approved')<a class="button compact secondary" href="{{ route('marketplace.public.maker', $shop->slug) }}">Visit shop</a>@endif
                    @include('marketplace.applications.submission')
                    @if($entry->feedback)<p class="call-note">Last message to maker · {{ $entry->feedback }}</p>@endif
                    @if($editable && $market->starts_at->isFuture() && ($reviewable || $entry->status === 'offered'))
                        @if($reviewable)
                            <details class="private-review" @if(old('action') === 'score') open @endif>
                                <summary>Private score &amp; notes · Organizers only</summary>
                                <form class="form-grid call-line" method="post" action="{{ route('marketplace.public.applications.review', [$market->id, $shop->id]) }}">
                                @csrf<input type="hidden" name="revision" value="{{ $entry->revision }}">
                                <label>Your score<select name="score" required><option value="">Choose 1 to 5</option>@foreach(range(1,5) as $score)<option @selected(($review['score'] ?? null) === $score)>{{ $score }}</option>@endforeach</select></label>
                                <label>Private note<textarea name="note" maxlength="1200">{{ $review['note'] ?? '' }}</textarea></label>
                                <div><button class="button compact secondary" name="action" value="score">Save private review</button></div>
                                </form>
                            </details>
                        @endif
                        <form method="post" class="call-line" action="{{ route('marketplace.public.applications.review', [$market->id, $shop->id]) }}">
                            @csrf<input type="hidden" name="revision" value="{{ $entry->revision }}">
                            <label>Message to {{ $shop->name }}<textarea name="feedback" maxlength="1200" placeholder="Required when requesting changes"></textarea></label>
                            <p>An offer holds the space. The maker joins the roster after confirming.</p>
                            <div class="inline-actions">
                                @if($reviewable)
                                    @if(! $call->capacity || $reserved < $call->capacity)<button class="button compact" name="action" value="offer">Offer a space</button>@endif
                                    @if($entry->status !== 'waitlisted')<button class="button compact secondary" name="action" value="waitlist">Waitlist</button>@endif
                                @endif
                                <button class="button compact secondary" name="action" value="revision">Request changes</button>
                                <button class="button compact secondary" name="action" value="decline">Decline</button>
                            </div>
                        </form>
                    @endif
                @endif
            </details>
        @empty
            <p>Applications will appear here when makers submit them. Private drafts stay with the maker.</p>
        @endforelse
    </section>
    @include('marketplace.applications.booths')
    <section class="paper">
        <h2>{{ $estimate['enrolled'] ? 'Booking estimate' : 'Optional organizer pilot' }}</h2>
        <p>{{ $estimate['paid'] }} fully paid, confirmed {{ $estimate['paid'] === 1 ? 'booth' : 'booths' }} ·
            <strong>{{ '$'.number_format($estimate['cents'] / 100, 2) }}</strong> estimated for this date.
            {{ $estimate['free'] ? 'Your first enrolled event is free.' : 'The maximum for this date is $'.number_format($estimate['cap'] / 100, 2).'.' }}</p>
        <a class="text-link" href="{{ route('marketplace.public.organizer.payments', $market->id) }}#booking-fees">Review pricing &amp; booth payments</a>
    </section>
</div>
@endsection
@push('scripts')
<script>
(() => {
    const settings = document.querySelector('#call-settings');
    if (settings) {
        const update = () => {
            const mode = settings.querySelector('[name=mode]:checked')?.value;
            settings.elements.namedItem('url').disabled = mode !== 'external';
            settings.querySelectorAll('[data-mode]').forEach(group => {
                group.hidden = group.dataset.mode !== mode;
                if (group instanceof HTMLFieldSetElement) group.disabled = group.hidden;
            });
        };
        settings.addEventListener('change', update);
        window.addEventListener('pageshow', update);
        update();
    }
    const search = document.querySelector('#call-search');
    const state = document.querySelector('#call-state');
    if (search && state) {
        const filter = () => {
            const rows = [...document.querySelectorAll('#review [data-state]')];
            rows.forEach(row => row.hidden = Boolean(state.value && state.value !== row.dataset.state)
                || !row.dataset.shop.toLowerCase().includes(search.value.trim().toLowerCase()));
            document.querySelector('#call-empty').hidden = rows.some(row => !row.hidden);
        };
        search.addEventListener('input', filter);
        state.addEventListener('change', filter);
    }
})();
</script>
@endpush
