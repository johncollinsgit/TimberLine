@extends('marketplace.layout')
@section('title', 'Applications & booths · '.$market->name)
@include('marketplace.applications.style')
@section('content')
<div class="page-shell mm-call">
    @include('marketplace.partials.organizer-tools', ['deskPage'=>'applications'])
    <h1>{{ $market->name }}</h1>
    <p>{{ $market->dateLabel() }} · {{ $market->address }}</p>
    @if($market->hasCancellationNotice)
        <p class="notice" role="status"><strong>Date canceled.</strong> Applications and booth history are still available.</p>
    @endif
    <nav class="feed-tabs" aria-label="{{ $market->hasCancellationNotice ? 'Date history' : 'Plan this date' }}">
        @if($editable)<a href="#settings" data-open-call-settings>Application settings</a>@endif
        <a href="#review">Applications ({{ $entries->count() }})</a>
        <a href="#booths">{{ $market->hasCancellationNotice ? 'Booth history' : 'Booths ('.$reserved.' reserved'.($call->capacity ? ' of '.$call->capacity : '').')' }}</a>

    </nav>
    @if($editable)
        @php
            $details = $call->details;
        @endphp
        <details class="paper" id="settings" @if(! $call->exists || request()->boolean('settings') || ($errors->any() && !request()->filled('application'))) open @endif>
            <summary>How makers join this date</summary>
            @if($market->status === 'draft')
                <p>This date is a draft. Makers can’t apply here until the market team publishes it.</p>
            @else
                <p>Applies to this date. Existing applications and offers stay on record.</p>
            @endif
            <form method="post" class="form-grid" action="{{ route('marketplace.public.applications.configure', $market->id) }}" id="call-settings">
                @csrf
                <input type="hidden" name="revision" value="{{ $call->revision }}">
                <div class="full call-options">
                    @foreach(\App\Models\Marketplace\MarketCall::MODES as $value => $label)
                        <label><input type="radio" name="mode" value="{{ $value }}" @checked(old('mode', $call->mode) === $value)>
                            <span>{{ $value === 'hosted' ? 'Apply here' : $label }}</span>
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
                <div class="full call-actions">
                    <button type="button" class="button secondary" data-preview-questions data-mode="hosted" hidden>Preview questions</button>
                    <button class="button">Save this date</button>
                </div>
            </form>
            @if($market->status === 'published' && $call->mode === 'hosted')
                <a class="button compact secondary" href="{{ route('marketplace.public.applications.apply', $market->id) }}">View maker application</a>
            @endif
            <dialog class="call-preview" aria-labelledby="call-preview-title" id="call-question-preview">
                <div class="call-preview-head">
                    <h2 id="call-preview-title">Questions for makers</h2>
                    <form method="dialog"><button class="button secondary" autofocus>Close</button></form>
                </div>
                <p>{{ $market->name }} · {{ $market->dateLabel() }}</p>
                <ul data-question-list></ul>
                <p data-empty-questions hidden>No extra questions for this date.</p>
            </dialog>
        </details>
    @endif
    <section class="paper" id="review">
        <h2>Maker applications</h2>
        @unless($market->hasCancellationNotice)
            <nav class="review-queues" aria-label="Application queues">
                @foreach(\App\Http\Controllers\Marketplace\ApplicationsController::QUEUES as $key => $label)
                    <a href="{{ route('marketplace.public.applications.manage', ['marketId' => $market->id, 'queue' => $key === 'all' ? null : $key]) }}#review"
                        @if($key === 'all') aria-label="All applications ({{ $queueCounts[$key] }})" @endif
                        @if($queue === $key) aria-current="page" @endif>{{ $label }} <span>{{ $queueCounts[$key] }}</span></a>
                @endforeach
            </nav>
        @endunless
        @if($visible->isNotEmpty() && (!$market->hasCancellationNotice || $visible->count() > 1))
            <div class="form-grid review-filters">
                @if($queue === 'all')
                <label>Status<select id="call-state"><option value="">All applications</option>
                    @foreach($entries->pluck('status')->unique() as $state)<option value="{{ $state }}">{{ ucfirst($state) }} ({{ $entries->where('status', $state)->count() }})</option>@endforeach
                </select></label>
                @endif
                <label>Find a shop<input type="search" id="call-search" placeholder="Name or category"></label>
            </div>
            <p id="call-empty" role="status" hidden>No applications match those filters.</p>
        @endif
        @forelse($visible as $entry)
            @php
                $shop = $entry->maker;
                $response = $entry->submission;
                $category = $response['category'] ?? 'No category provided';
                $mine = $personal->contains($entry->maker_id);
                $reviewable = in_array($entry->status, \App\Models\Marketplace\MakerApplication::REVIEWABLE, true);
                $review = $entry->reviews[$identity->id] ?? [];
                $selected = request()->integer('application') === $shop->id;
                $reviewAction = $selected ? old('action') : null;
                $canDecide = $editable && $market->starts_at->isFuture() && ($reviewable || $entry->status === 'offered');
                $assigned = $entry->status === 'confirmed' ? $roster->firstWhere('id', $shop->id)?->pivot : null;
                $label = match ($entry->status) {
                    'submitted' => $market->hasCancellationNotice ? 'Submitted' : 'New',
                    'offered' => $market->hasCancellationNotice ? 'Offer closed' : 'Awaiting confirmation',
                    default => ucfirst($entry->status),
                };
            @endphp
            <details class="review-entry" data-state="{{ $entry->status }}" data-shop="{{ $shop->name }} {{ $category }}"
                     id="application-{{ $shop->id }}" @if($selected)open @endif>
                <summary>
                    <span><strong>{{ $shop->name }}</strong><small>{{ $category }}@if(!$mine && $entry->score()) · {{ number_format($entry->score(), 1) }}/5 @endif</small></span>
                    <span class="review-state" data-label="{{ $entry->status }}">{{ $label }}</span>
                </summary>
                <div class="review-body">
                    @if($mine)
                        <p>Another organizer must review your shop.</p>
                    @else
                        @if($assigned?->status === 'approved' && $shop->status === 'approved')
                            <div class="review-booth">
                                <span>{{ filled($assigned->booth) ? 'Booth '.$assigned->booth : 'Booth unassigned' }}</span>
                                @if($editable)<a class="button compact" href="{{ route('marketplace.public.applications.manage', ['marketId' => $market->id, 'booth_maker' => $shop->id]) }}#booth-maker-{{ $shop->id }}">{{ filled($assigned->booth) ? 'Edit booth' : 'Assign booth' }}</a>@endif
                            </div>
                        @endif
                        @if($entry->status === 'offered' && !$market->hasCancellationNotice)<p>The maker must confirm before you can assign a booth.</p>@endif
                        @if($selected && $nextApplication)
                            <a class="button compact next-application" href="{{ route('marketplace.public.applications.manage', ['marketId' => $market->id, 'application' => $nextApplication, 'queue' => $queue]) }}#application-{{ $nextApplication }}">Next application</a>
                        @endif
                        @if($canDecide)
                            @include('marketplace.applications.review-actions')
                        @endif
                        @if($entry->feedback)
                            <p class="review-feedback"><strong>Last message to maker</strong><br>{{ $entry->feedback }}</p>
                        @endif
                        <details class="review-panel">
                            <summary>Application answers</summary>
                            <div>
                                @include('marketplace.applications.submission')
                                @if($shop->status === 'approved')<a class="button compact secondary" href="{{ route('marketplace.public.maker', $shop->slug) }}">Visit shop</a>@endif
                            </div>
                        </details>
                    @endif
                </div>
            </details>
        @empty
            <p>{{ match($queue) { 'review' => 'No applications need your review.', 'follow-up' => 'No applications are waiting for follow-up.', default => 'Submitted applications will appear here.' } }}</p>
        @endforelse
    </section>
    @include('marketplace.applications.booths')
    @if(!$market->hasCancellationNotice || $estimate['enrolled'])
        <details class="paper booking-estimate">
            <summary><span>{{ $estimate['enrolled'] ? 'Booking estimate' : 'Optional organizer pilot' }}</span>
                <strong>{{ '$'.number_format($estimate['cents'] / 100, 2) }}</strong>
            </summary>
            <p>{{ $estimate['paid'] }} fully paid, confirmed {{ $estimate['paid'] === 1 ? 'booth' : 'booths' }}.
                {{ $estimate['free'] ? 'Your first enrolled event is free.' : 'The maximum for this date is $'.number_format($estimate['cap'] / 100, 2).'.' }}</p>
            <a class="button compact secondary" href="{{ route('marketplace.public.organizer.payments', $market->id) }}#booking-fees">View booth pricing</a>
        </details>
    @endif
</div>
@endsection
@push('scripts')
<script>
(() => {
    const settings = document.querySelector('#call-settings');
    if (settings) {
        const editor = settings.closest('details');
        const openEditor = () => { editor.open = true; };
        document.querySelector('[data-open-call-settings]').addEventListener('click', openEditor);
        if (location.hash === '#settings') openEditor();
        const preview = document.getElementById('call-question-preview');
        const button = settings.querySelector('[data-preview-questions]');
        button.addEventListener('click', () => {
            const questions = [];
            for (const field of settings.querySelectorAll('[data-code]')) {
                if (field.value !== 'off') questions.push([field.labels[0].textContent, field.value]);
            }
            for (const input of [...settings.querySelectorAll('[data-extra] input'), settings.elements.namedItem('question')]) {
                if (input.value.trim()) questions.push([input.value.trim(), 'required']);
            }
            const list = preview.querySelector('[data-question-list]');
            list.replaceChildren(...questions.map(([label, requirement]) => {
                const row = document.createElement('li');
                const text = document.createElement('span');
                const status = document.createElement('small');
                text.textContent = label;
                status.textContent = requirement === 'required' ? 'Required' : 'Optional';
                row.append(text, status);
                return row;
            }));
            list.hidden = questions.length === 0;
            preview.querySelector('[data-empty-questions]').hidden = questions.length !== 0;
            preview.showModal();
        });
        const update = () => {
            const mode = settings.querySelector('[name=mode]:checked')?.value;
            settings.elements.namedItem('url').disabled = mode !== 'external';
            settings.querySelectorAll('[data-mode]').forEach(group => {
                group.hidden = group.dataset.mode !== mode;
                if (group instanceof HTMLFieldSetElement) group.disabled = group.hidden;
            });
            button.hidden = mode !== 'hosted' || typeof preview.showModal !== 'function';
        };
        settings.addEventListener('change', update);
        window.addEventListener('pageshow', update);
        update();
    }
    const search = document.querySelector('#call-search');
    const state = document.querySelector('#call-state');
    if (search) {
        const filter = () => {
            const rows = [...document.querySelectorAll('#review [data-state]')];
            rows.forEach(row => row.hidden = Boolean(state?.value && state.value !== row.dataset.state)
                || !row.dataset.shop.toLowerCase().includes(search.value.trim().toLowerCase()));
            document.querySelector('#call-empty').hidden = rows.some(row => !row.hidden);
        };
        search.addEventListener('input', filter);
        state?.addEventListener('change', filter);
    }
})();
</script>
@endpush
