@php
    $replyId = old('reply_to_id', $question?->id);
    $selectedReply = is_scalar($replyId) && (int) $replyId > 0 ? (int) $replyId : null;
@endphp
<div id="reply-context" class="story-answer-context" @if(!$selectedReply) hidden @endif>
    <input type="hidden" name="reply_to_id" value="{{ $selectedReply }}">
    <div aria-live="polite">
        <strong>{{ $question ? 'Replying to '.$question->public_name : 'Comment unavailable' }}</strong>
        <span>{{ $question ? Str::limit(Str::squish($question->body ?: $question->photo?->alt), 90) : '' }}</span>
    </div>
    <a href="{{ route('marketplace.public.community.show', ['entry' => $replyTo->id, 'page' => $replies->currentPage()]) }}#comments" data-cancel-answer>Cancel</a>
</div>
