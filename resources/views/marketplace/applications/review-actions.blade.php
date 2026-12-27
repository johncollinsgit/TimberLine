@php($hasEvent = isset($response['event'][0], $response['event'][2], $response['event'][3]))
@php($canOffer = $reviewable && $hasEvent && (!$call->capacity || $reserved < $call->capacity))
<form id="decision-{{ $shop->id }}" method="post" action="{{ route('marketplace.public.applications.review', [$market->id, $shop->id]) }}">
    @csrf
    <input type="hidden" name="revision" value="{{ $entry->revision }}">
    <input type="hidden" name="queue" value="{{ $queue }}">
    @if($canOffer)<button class="button compact offer-space" name="action" value="offer">Offer a space</button>
    @elseif($reviewable && !$hasEvent)<p class="review-capacity">Request a revision so the maker can confirm the date and location.</p>
    @elseif($reviewable)<p class="review-capacity">All spaces are held or confirmed.</p>@endif
    <details class="review-panel review-decisions" @if($reviewAction && $reviewAction !== 'score')open @endif>
        <summary>{{ $canOffer ? 'Add a message or see other decisions' : 'Review options' }}</summary>
        <div>
            <label>Message to maker<textarea name="feedback" rows="2" maxlength="1200">{{ $reviewAction !== 'score' && $selected ? old('feedback') : '' }}</textarea></label>
            @if($selected)@error('feedback')<p class="review-error" role="alert">{{ $message }}</p>@enderror @endif
            <div class="review-alternatives">
                @if($reviewable && $entry->status !== 'waitlisted')<button class="button compact secondary" name="action" value="waitlist">Waitlist</button>@endif
                <button class="button compact secondary" name="action" value="revision">Request changes</button>
                <button class="button compact secondary" name="action" value="decline">Decline</button>
            </div>
        </div>
    </details>
</form>
@if($reviewable)
    <details class="review-panel" @if($reviewAction === 'score')open @endif>
        <summary>Private score &amp; notes</summary>
        <form method="post" action="{{ route('marketplace.public.applications.review', [$market->id, $shop->id]) }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $entry->revision }}">
            <input type="hidden" name="queue" value="{{ $queue }}">
            <label>Your score<select name="score" required><option value="">Choose 1 to 5</option>
                @foreach(range(1,5) as $score)<option @selected((int) ($reviewAction === 'score' ? old('score') : ($review['score'] ?? 0)) === $score)>{{ $score }}</option>@endforeach
            </select></label>
            @if($selected)@error('score')<p class="review-error" role="alert">{{ $message }}</p>@enderror @endif
            <label>Private note<textarea name="note" rows="2" maxlength="1200">{{ $reviewAction === 'score' ? old('note') : ($review['note'] ?? '') }}</textarea></label>
            @if($selected)@error('note')<p class="review-error" role="alert">{{ $message }}</p>@enderror @endif
            <button class="button compact secondary" name="action" value="score">Save private review</button>
        </form>
    </details>
@endif
