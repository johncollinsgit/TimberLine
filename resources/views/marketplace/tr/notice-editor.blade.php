@php
    $today = now($noticeZone)->toDateString();
    $selectedDate = old('notice_for', $notice['target'] ?? '');
    $expires = $notice['until'] ?? ($isVenue ? $today : $market->ends_at->copy()->timezone($noticeZone)->toDateString());
    $isCancellation = old('notice_type', $notice['type'] ?? 'update') === 'cancelled';
    $persistentCancellation = ($notice['type'] ?? null) !== 'cancelled' || ($notice['keep_closed'] ?? false);
    $hideExpiry = $isCancellation && $persistentCancellation;
@endphp
<details class="customize-block" @if($errors->has('notice_*')) open @endif>
    <summary>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h5l10-5v16L9 15H4a2 2 0 0 1-2-2v-2a2 2 0 0 1 2-2ZM9 9v6m-4 0 2 6h3l-1-6M22 10v4"/></svg>
        Announcement
        @if($notice)<span class="posted">Active</span>@endif
    </summary>
    <div class="customize-fields">
        @if(($notice['type'] ?? null) === 'cancelled' && !($canCancelNotice ?? false))
            <p>Only an administrator or authorized coordinator can change this cancellation.</p>
        @else
        <input type="hidden" name="notice_keep_closed" value="{{ $persistentCancellation ? 1 : 0 }}">
        <label>Message
            <textarea rows="2" name="notice_text" maxlength="180" placeholder="A short update for visitors">{{ old('notice_text', $notice['text'] ?? '') }}</textarea>
        </label>
        <div data-notice-settings>
            <label>Type
                <select name="notice_type">
                    @foreach(\App\Services\Marketplace\MarketNotices::TYPES as $value => $label)
                        @if($value !== 'cancelled' || (($canCancelNotice ?? false) && (!$isVenue || $noticeDates->isNotEmpty())))
                            <option value="{{ $value }}" @selected(old('notice_type', $notice['type'] ?? 'update') === $value)>{{ $label }}</option>
                        @endif
                    @endforeach
                </select>
            </label>
            @if($isVenue && $noticeDates->isNotEmpty())
                <label>Applies to
                    <select name="notice_for">
                        <option value="">Whole market</option>
                        @foreach($noticeDates as $option)
                            <option value="{{ $option->id }}" data-end="{{ $option->ends_at->copy()->timezone($option->timezone)->toDateString() }}" @selected((string)$selectedDate === (string)$option->id)>
                                {{ $option->starts_at->copy()->timezone($option->timezone)->format('M j, Y') }} · {{ $option->name }}
                            </option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label data-notice-expiry @if($hideExpiry)hidden @endif>Show through
                <input type="date" name="notice_until" min="{{ $today }}" value="{{ old('notice_until', $expires) }}">
            </label>
            <small data-notice-warning>{{ $hideExpiry ? 'Applications and booth changes stay closed until you clear this notice. Manage existing bookings separately.' : 'Local market time. A date notice ends when the event ends.' }}</small>
            <button type="button" data-clear-notice>Clear announcement</button>
        </div>
        @endif
    </div>
</details>
