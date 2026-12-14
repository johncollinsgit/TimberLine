@extends('marketplace.layout')
@section('title', 'Maker application · '.$market->name)
@include('marketplace.applications.style')
@section('content')
<div class="page-shell mm-call">
    <a class="text-link" href="{{ route('marketplace.public.markets.show', $market->slug) }}">Back to the event</a>
    <h1>{{ $market->name }}</h1>
    <p>{{ $market->dateLabel() }} · {{ $market->address }}</p>
    @if($maker)
        <div class="inline-actions">
            <a class="text-link" href="{{ route('marketplace.public.maker.dashboard', $maker->id) }}?tab=markets">{{ $maker->name }} · All market dates</a>
            @if($shops->count() > 1)<a class="text-link" href="{{ route('marketplace.public.applications.apply', $market->id) }}">Change shop</a>@endif
        </div>
    @endif
    @if($entry)
        <section class="paper">
            <h2>{{ \App\Models\Marketplace\MakerApplication::STATES[$entry->status] }}</h2>
            @if($entry->feedback)<p class="call-note">{{ $entry->feedback }}</p>@endif
            @if($vendor?->status === 'confirmed' && $market->status === 'published' && $maker?->status === 'approved')
                <a class="text-link" href="{{ route('marketplace.public.organizer.messages', ['marketId' => $market->id, 'channel' => 'vendors']) }}">Vendor messages</a>
            @endif
            @if($vendor)
                <a class="button compact" href="{{ $vendor->privateUrl() }}">Review booth offer &amp; forms · {{ $vendor->rosterStatus() }}</a>
            @elseif($entry->status === 'offered')
                <p>Confirm only if you can attend this date and agree to the terms below. Your shop will then appear on the public roster.</p>
            @elseif($entry->status === 'confirmed')
                <p>You’re on the roster. {{ $participation?->booth ? 'Find your space at booth '.$participation->booth.'.' : 'Your booth assignment will appear here.' }}</p>
            @elseif($entry->status === 'waitlisted')
                <p>We’ll leave a note in your inbox if the organizer offers you a space.</p>
            @endif
            @if($entry->submitted_at)
                <details @if($entry->status === 'offered') open @endif>
                    <summary>What you submitted · {{ $entry->submitted_at->timezone($market->timezone)->format('M j, Y') }}</summary>
                    @include('marketplace.applications.submission', ['response' => $entry->submission, 'shop' => $maker])
                </details>
            @endif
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
        </section>
    @endif
    @if($editable || (! $maker && $call?->accepting($market)))
        <section class="paper">
            <h2>Before you apply</h2>
            @if($call->closes_at)<p>Applications close {{ $call->closes_at->timezone($market->timezone)->format('M j, Y · g:i a T') }}.</p>@endif
            @if($call->details['fee'] ?? null)<p>Booth fee · {{ $call->details['fee'] }}</p>@endif
            @if($call->details['terms'] ?? null)<p class="call-note">{{ $call->details['terms'] }}</p>@endif
            <p>There’s no charge to apply here. The organizer handles any booth fees separately. Your application stays between your shop and the organizers.</p>
            @if(! $identity)
                <a class="button compact" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Sign in or start a maker profile</a>
                <p>Then open this date under Markets and shows in your maker dashboard.</p>
            @elseif(! $maker && $shops->isEmpty())
                <a class="button compact" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Set up a shop first</a>
            @elseif(! $maker)
                <h3>Choose your shop</h3>
                @foreach($shops as $shop)
                    <a class="button compact secondary" href="{{ route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $shop->id]) }}">{{ $shop->name }}</a>
                @endforeach
            @endif
        </section>
    @elseif(! $entry)
        <section class="paper">
            @if(in_array($participation?->status, ['approved','applied','invited'], true))
                <p>Check this date in your maker dashboard to manage your existing participation.</p>
            @elseif($call?->mode === 'external')
                @include('marketplace.applications.invitation', ['marketCall' => $call, 'callsLoaded' => true])
            @elseif(! $maker && $shops->count() > 1)
                @foreach($shops as $shop)<a class="button compact secondary" href="{{ route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $shop->id]) }}">Check {{ $shop->name }}</a>@endforeach
            @else
                <p>This date isn’t taking new applications here.</p>
                @if(! $identity)<a class="text-link" href="{{ route('marketplace.public.join', ['role' => 'maker']) }}">Sign in to check your application</a>@endif
            @endif
        </section>
    @endif
    @if($editable && $maker)
        @php
            $draft = $entry?->submission ?? [];
            $photos = app(\App\Services\Marketplace\MakerProfile::class)->photos($maker);
            $requirements = $call->details['requirements'] ?? [];
            $applicationScope = $market->id.'-'.$maker->id.'-'.$call->revision;
            $retry = old('application_scope') === $applicationScope;
            $answerFor = static function (string $field, $saved = '') use ($retry): string {
                $value = $retry ? old($field, $saved) : $saved;
                return is_string($value) ? $value : '';
            };
        @endphp
        <section class="paper">
            <h2>Apply with {{ $maker->name }}</h2>
            <form method="post" action="{{ route('marketplace.public.applications.submit', [$market->id, $maker->id]) }}" class="form-grid" id="maker-application">
                @csrf
                <input type="hidden" name="application_scope" value="{{ $applicationScope }}">
                <input type="hidden" name="revision" value="{{ $entry?->revision ?? 0 }}">
                <input type="hidden" name="call_revision" value="{{ $call->revision }}">
                <input type="hidden" name="event_version" value="{{ app(\App\Services\Marketplace\MarketApplications::class)->eventVersion($market) }}">
                <label>Category
                    @if($call->categories())
                        <select name="category" required>
                            <option value="">Choose a category</option>
                            @foreach($call->categories() as $category)<option @selected($answerFor('category', $draft['category'] ?? '') === $category)>{{ $category }}</option>@endforeach
                        </select>
                    @else
                        <input name="category" maxlength="120" required value="{{ $answerFor('category', $draft['category'] ?? '') }}" placeholder="Ceramics, fiber art, baked goods…">
                    @endif
                </label>
                <label>Portfolio link (optional)<input type="url" name="portfolio" maxlength="1000" placeholder="https://" value="{{ $answerFor('portfolio', $draft['portfolio'] ?? '') }}"></label>
                <label class="full">What do you make, and how?<textarea name="statement" rows="5" maxlength="2500" required>{{ $answerFor('statement', $draft['statement'] ?? \Illuminate\Support\Str::limit($maker->story, 2500, '')) }}</textarea></label>
                @if($photos && !isset($requirements['portfolio_set']))
                    @php($samples = $retry ? (array) old('photos', []) : (empty($draft['jury_photos']) ? ($draft['photos'] ?? []) : []))
                    <fieldset class="full"><legend>Show up to five photos from your gallery</legend>
                        <div class="samples">
                            @foreach($photos as $photo => $caption)
                                <label><input type="checkbox" name="photos[]" value="{{ $photo }}" @checked(in_array($photo, $samples, true))>
                                    <img src="{{ route('marketplace.public.maker.photos.preview', [$maker->id, $photo]) }}" alt="" loading="lazy">{{ $caption }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                <label class="full">Space, power or access needs (optional)<textarea name="booth_needs" maxlength="1000">{{ $answerFor('booth_needs', $draft['booth_needs'] ?? '') }}</textarea></label>
                @include('marketplace.applications.questions')
                @if($call->details['question'] ?? null)
                    <label class="full">{{ $call->details['question'] }}<textarea name="answer" maxlength="1500" required>{{ $answerFor('answer', ($draft['question'] ?? null) === $call->details['question'] ? ($draft['answer'] ?? '') : '') }}</textarea></label>
                @endif
                <label class="full check"><input type="checkbox" name="agree" value="1" required> I’ve reviewed this date, location and booth terms. I’ll confirm my attendance if I accept an offer.</label>
                <div class="full inline-actions">
                    @if($maker->status === 'approved')<button class="button compact" name="action" value="submit">Send application</button>
                    @else<p>Save a draft while your shop is awaiting approval.</p>@endif
                    <button class="button compact secondary" name="action" value="draft" formnovalidate>Save private draft</button>
                </div>
            </form>
        </section>
    @endif
</div>
@endsection
