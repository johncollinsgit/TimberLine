@extends($popup ? 'marketplace.applications.popup' : 'marketplace.layout')
@section('title', 'Maker application · '.$market->name)
@include('marketplace.applications.style')
@section('content')
@if($saved)
    <section class="mm-call popup-success" data-application-saved="{{ $entry->status === 'submitted' ? 'submitted' : 'draft' }}" role="status">
        <h1>{{ $entry->status === 'submitted' ? 'Application sent' : 'Private draft saved' }}</h1>
        <p>{{ $maker->name }} · {{ $market->name }}<br>{{ $market->dateLabel() }}</p>
        <button type="button" class="button compact" data-application-done>Done</button>
    </section>
@else
@php
    $showBooth = !$popup && $maker?->status === 'approved' && $participation?->status === 'approved'
        && $market->ends_at->isFuture() && !$market->hasCancellationNotice;
@endphp
<div @class(['page-shell mm-call', 'call-response' => !$popup && ($entry || ($basketPreview ?? false)), 'mb-apply' => $basketPreview ?? false])>
    @unless($popup)
        <a class="button compact secondary" href="{{ route('marketplace.public.markets.show', $market->slug) }}">Back to the event</a>
    @endunless
    <h1>{{ $market->name }}</h1>
    <p>{{ $market->dateLabel() }} · {{ $market->address }}</p>
    @if($market->hasCancellationNotice)
        <p class="call-note">The organizer cancelled this date.</p>
    @endif
    @if($maker && ! $popup && (!($basketPreview ?? false) || $entry || $shops->count() > 1))
        <div class="inline-actions">
            @if($basketPreview ?? false)
                @if($entry)<a class="button compact secondary" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}?tab=markets">{{ $maker->name }} · My markets</a>@endif
                @if($shops->count() > 1)<a class="button compact secondary" href="{{ route('marketplace.public.applications.apply', $market->id) }}">Change shop</a>@endif
            @else
                <a class="button compact secondary" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}?tab=markets">{{ $maker->name }} · All market dates</a>
                @if($shops->count() > 1)<a class="text-link" href="{{ route('marketplace.public.applications.apply', $market->id) }}">Change shop</a>@endif
            @endif
        </div>
    @endif
    @if($popup && $entry)
        @if($entry->feedback)<p class="call-note">{{ $entry->feedback }}</p>@endif
        @unless($editable)
            <p>{{ \App\Models\Marketplace\MakerApplication::STATES[$entry->status] }} · {{ $maker->name }}</p>
            <a class="text-link" target="_top" href="{{ route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $maker->id]) }}">Open full application</a>
        @endunless
    @elseif($entry)
        <section class="paper">
            <h2>{{ \App\Models\Marketplace\MakerApplication::STATES[$entry->status] }}</h2>
            @if($showBooth)
                @include('marketplace.applications.current-booth')
            @endif
            @if($entry->feedback)
                @if($entry->status === 'confirmed')
                    <details><summary>Earlier message from the organizer</summary><p class="call-note">{{ $entry->feedback }}</p></details>
                @else
                    <p class="call-note">{{ $entry->feedback }}</p>
                @endif
            @endif
            @if($identity && $entry->status === 'confirmed' && $market->status === 'published' && \App\Services\Marketplace\MarketAudience::vendorDates($identity)->where('market_id', $market->id)->exists())
                <a class="button secondary compact" href="{{ route('marketplace.public.market.questions', [$market->id, 'vendors']) }}">Vendor Q&amp;A</a>
            @endif
            @if($vendor?->status === 'confirmed' && $market->status === 'published' && $maker?->status === 'approved')
                <a class="text-link" href="{{ route('marketplace.public.organizer.messages', ['marketId' => $market->id, 'channel' => 'vendors']) }}">Vendor messages</a>
            @endif
            @unless($market->hasCancellationNotice)
                @if($vendor)
                    <a class="button compact" href="{{ $vendor->privateUrl() }}">Review booth offer &amp; forms · {{ $vendor->rosterStatus() }}</a>
                @elseif($entry->status === 'offered')
                    @if($entry->submission['fee'] ?? null)<p><strong>Booth fee · {{ $entry->submission['fee'] }}</strong></p>@endif
                    @if($entry->submission['terms'] ?? null)<p class="call-note">{{ $entry->submission['terms'] }}</p>@endif
                    @include('marketplace.series.booth-terms', ['terms' => $entry->submission])
                    <p>Confirm to accept the terms and add your shop to the public roster for this date.</p>
                @elseif($entry->status === 'waitlisted')
                    <p>We’ll leave a note in your inbox if the organizer offers you a space.</p>
                @endif
            @endunless
            @if($market->starts_at->isFuture() && in_array($entry->status, ['draft','submitted','revision','waitlisted','offered'], true))
                @unless($vendor && $entry->status === 'offered')
                <form class="inline-actions" method="post" action="{{ route('marketplace.public.applications.submit', [$market->id, $maker->id]) }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $entry->revision }}">
                    @if($entry->status === 'offered' && $call && $maker->status === 'approved')
                        <button class="button compact" name="action" value="confirm">Confirm my attendance</button>
                    @endif
                    <details><summary>{{ $entry->status === 'offered' ? 'Release this space' : 'Withdraw' }}</summary>
                        <button class="button compact secondary" name="action" value="withdraw">Confirm withdrawal</button>
                    </details>
                </form>
                @endunless
            @endif
            @if($entry->submitted_at)
                @if(($basketPreview ?? false) && !$editable)
                    @include('marketplace.applications.alerts', ['manage' => true])
                @endif
                <details>
                    <summary>What you submitted · {{ $entry->submitted_at->timezone($market->timezone)->format('M j, Y') }}</summary>
                    @include('marketplace.applications.submission', ['response' => $entry->submission, 'shop' => $maker])
                </details>
            @endif
        </section>
    @endif
    @if($editable || (! $maker && $call?->accepting($market)))
        @php
            $compactTerms = $popup || (($basketPreview ?? false) && $maker);
        @endphp
        <section @class(['paper', 'mb-terms' => ($basketPreview ?? false) && $compactTerms])>
            @unless($compactTerms)<h2>Before you apply</h2>@endunless
            @if($compactTerms)<div class="event-costs">@endif
            @if($call->closes_at)<p>{{ $compactTerms ? 'Apply by' : 'Applications close' }} {{ $call->closes_at->timezone($market->timezone)->format($compactTerms ? 'M j · g:i a T' : 'M j, Y · g:i a T') }}</p>@endif
            @if($call->details['fee'] ?? null)
                <p>Booth fee · {{ $call->details['fee'] }}</p>
            @endif
            @if($compactTerms)</div>@endif
            @if($call->details['terms'] ?? null)<p class="call-note">{{ $call->details['terms'] }}</p>@endif
            @include('marketplace.series.booth-terms', ['terms' => $call->details])
            @if($popup || ($basketPreview ?? false))
                <small>Free to apply · Shared only with organizers</small>
            @else
                <p>There’s no charge to apply here. The organizer handles any booth fees separately. Your application stays between your shop and the organizers.</p>
            @endif
            @if(! $identity || (! $maker && $shops->isEmpty()))
                @if($basketPreview ?? false)
                    <form class="inline-actions" method="post" action="{{ route('marketplace.public.applications.sign-in', $market->id) }}">
                        @csrf
                        @if($identity)
                            <button class="button compact">Set up a shop</button>
                        @else
                            <button class="button compact" name="signup" value="1">Create a maker account</button>
                            <button class="button compact secondary">Sign in to apply</button>
                        @endif
                    </form>
                @elseif($identity)
                    <a class="button compact" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Set up a shop first</a>
                @else
                    <a class="button compact" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Sign in or start a maker profile</a>
                    <p>Then open this date under Markets and shows in your maker dashboard.</p>
                @endif
            @elseif(! $maker)
                <h3>Choose your shop</h3>
                @foreach($shops as $shop)
                    <a class="button compact secondary" href="{{ route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $shop->id]) }}">{{ $shop->name }}</a>
                @endforeach
            @endif
        </section>
    @elseif(! $entry && (! $market->hasCancellationNotice || ! $maker))
        <section class="paper">
            @if(in_array($participation?->status, ['approved','applied','invited'], true))
                @if($showBooth)
                    @include('marketplace.applications.current-booth')
                @endif
                @if($basketPreview ?? false)
                    <a class="button compact" href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets']) }}#market-{{ $market->id }}">Manage attendance</a>
                @else
                    <p>Check this date in your maker dashboard to manage your existing participation.</p>
                @endif
            @elseif($call?->mode === 'external')
                @include('marketplace.applications.invitation', ['marketCall' => $call, 'callsLoaded' => true])
            @elseif(! $maker && $shops->count() > 1)
                @foreach($shops as $shop)<a class="button compact secondary" href="{{ route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $shop->id]) }}">Check {{ $shop->name }}</a>@endforeach
            @else
                <p>This date isn’t taking new applications here.</p>
                @if(! $identity && ($basketPreview ?? false) && $market->starts_at->isFuture() && !$market->hasCancellationNotice)
                    <form method="post" action="{{ route('marketplace.public.applications.sign-in', $market->id) }}">
                        @csrf
                        <button class="button compact">Sign in to check your application</button>
                    </form>
                @elseif(! $identity && !($basketPreview ?? false))
                    <a class="text-link" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Sign in to check your application</a>
                @endif
            @endif
        </section>
    @endif
    @if($editable && $maker)
        @php
            $draft = $entry?->submission ?? $defaults;
            $profile = app(\App\Services\Marketplace\MakerProfile::class);
            $photos = $profile->photos($maker);
            $submitParams = [$market->id, $maker->id];
            if ($popup) {
                $submitParams['popup'] = 1;
            }
            $compactApplication = $popup || ($basketPreview ?? false);
            if ($compactApplication) {
                $bio = $profile->biography($maker);
            }
            $requirements = array_filter($call->details['requirements'] ?? [], fn ($mode) => in_array($mode, ['required', 'optional'], true));
            $applicationScope = $market->id.'-'.$maker->id.'-'.$call->revision;
            $eventVersion = app(\App\Services\Marketplace\MarketApplications::class)->eventVersion($market);
            $answerScope = $popup ? app(\App\Services\Marketplace\MakerPlanStamps::class)->stamp('popup-answers', [
                $identity->id, $applicationScope, $eventVersion, $entry?->revision, $defaults['revision'] ?? null,
            ]) : null;
            $retry = old('application_scope') === $applicationScope;
            $answerFor = static function (string $field, $saved = '') use ($retry): string {
                $value = $retry ? old($field, $saved) : $saved;
                return is_string($value) ? $value : '';
            };
            $statement = $answerFor('statement', $draft['statement'] ?? '');
        @endphp
        <section class="paper">
            @unless($popup)<h2>Apply with {{ $maker->name }}</h2>@endunless
            <form method="post" action="{{ route('marketplace.public.applications.submit', $submitParams) }}" class="form-grid" id="maker-application" @if($popup) data-answer-scope="{{ $answerScope }}" @endif>
                @csrf
                <input type="hidden" name="application_scope" value="{{ $applicationScope }}">
                <input type="hidden" name="revision" value="{{ $entry?->revision ?? 0 }}">
                <input type="hidden" name="call_revision" value="{{ $call->revision }}">
                <input type="hidden" name="event_version" value="{{ $eventVersion }}">
                <label @if($compactApplication) class="full" @endif>Category
                    @if($call->categories())
                        <select name="category" required>
                            <option value="">Choose a category</option>
                            @foreach($call->categories() as $category)<option @selected($answerFor('category', $draft['category'] ?? '') === $category)>{{ $category }}</option>@endforeach
                        </select>
                    @else
                        <input name="category" maxlength="120" required value="{{ $answerFor('category', $draft['category'] ?? '') }}" placeholder="Ceramics, fiber art, baked goods…">
                    @endif
                </label>
                @if($compactApplication)
                    <details class="full shop-details" @if(blank($statement) || $errors->hasAny(['statement', 'portfolio', 'booth_needs', 'photos', 'photos.*'])) open @endif>
                        <summary>
                            <span class="shop-summary">
                                <strong>{{ $entry || ($basketPreview ?? false) ? 'Shop details' : 'Review shop details' }}</strong>
                                @if(!($basketPreview ?? false) || $popup)<span>{{ $maker->name }}@if(filled($bio['location'] ?? null)) · {{ $bio['location'] }}@endif</span>@endif
                            </span>
                        </summary>
                @endif
                <label>Portfolio link (optional)<input type="url" name="portfolio" maxlength="1000" placeholder="https://" value="{{ $answerFor('portfolio', $draft['portfolio'] ?? '') }}"></label>
                <label class="full">What do you make, and how?<textarea name="statement" rows="{{ $popup ? 3 : 5 }}" maxlength="2500" required>{{ $statement }}</textarea></label>
                @if($photos && !isset($requirements['portfolio_set']))
                    @php($samples = $retry ? (array) old('photos', []) : (empty($draft['jury_photos']) ? ($draft['photos'] ?? []) : []))
                    <fieldset class="full"><legend>Show up to five photos from your gallery</legend>
                        <div class="samples">
                            @foreach($photos as $photo => $caption)
                                <label><input type="checkbox" name="photos[]" value="{{ $photo }}" @checked(in_array($photo, $samples, true))>
                                    <img src="{{ route('marketplace.public.maker.photos.preview', [$maker->id, $photo]) }}" alt="" loading="lazy">
                                    <span>{{ $caption }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                <label class="full">Space, power or access needs (optional)<textarea name="booth_needs" maxlength="1000">{{ $answerFor('booth_needs', $draft['booth_needs'] ?? '') }}</textarea></label>
                @if($compactApplication)</details>@endif
                @include('marketplace.applications.questions')
                @if($call->details['question'] ?? null)
                    <label class="full">{{ $call->details['question'] }}<textarea name="answer" maxlength="1500" required>{{ $answerFor('answer', ($draft['question'] ?? null) === $call->details['question'] ? ($draft['answer'] ?? '') : '') }}</textarea></label>
                @endif
                @if($basketPreview ?? false)
                    @include('marketplace.applications.alerts', ['manage' => false])
                @endif
                @if($maker->status === 'approved')
                    <label class="full form-choice">
                        <input type="checkbox" name="agree" value="1" required>
                        <span>I’ve reviewed the date, location and booth terms.<small>I’ll confirm if I accept an offer.</small></span>
                    </label>
                @else
                    <small class="full">You can submit after shop approval.</small>
                @endif
                <div class="full inline-actions">
                    @if($maker->status === 'approved')<button class="button compact" name="action" value="submit">Send application</button>@endif
                    <button @class(['button compact', 'secondary' => $maker->status === 'approved']) name="action" value="draft" formnovalidate>{{ $compactApplication ? 'Save draft' : 'Save private draft' }}</button>
                </div>
            </form>
        </section>
    @endif
</div>
@endif
@endsection
