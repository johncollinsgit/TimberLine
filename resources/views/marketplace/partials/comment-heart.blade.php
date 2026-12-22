@php
    $own = $member?->id === $note->identity_id;
    $likes = (int) $note->likes_count;
    $label = $likes.' '.Str::plural('like', $likes);
@endphp
@if(!$own || $likes || $note->viewer_likes)
    @if($member && (!$own || $note->viewer_likes))
        <form data-community-like data-comment-like method="post" action="{{ $endpoint }}">
            @csrf
            <input type="hidden" name="liked" value="{{ $note->viewer_likes ? 0 : 1 }}">
            @isset($edition)
                <input type="hidden" name="video_revision" value="{{ $edition }}">
                <input type="hidden" name="comments_page" value="{{ $filmComments->currentPage() }}">
                @if($clipOrigin)<input type="hidden" name="clip_origin" value="{{ $clipOrigin }}">@endif
            @endisset
            <button class="comment-heart" aria-pressed="{{ $note->viewer_likes ? 'true' : 'false' }}" aria-description="{{ $label }}" aria-label="{{ $note->viewer_likes ? 'Unlike comment' : 'Like comment' }}">
    @elseif($own)
        <span class="comment-heart" role="img" aria-label="{{ $label }}">
    @else
        <a class="comment-heart" href="{{ $commentLogin ?? route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'entry-'.$note->id]) }}" @if($shortDiscussion ?? false) data-clip-login @endif aria-label="Sign in to like this comment" aria-description="{{ $label }}">
    @endif
        @include('marketplace.partials.story-action-icon', ['actionIcon' => 'like'])
        <span data-like-count data-count="{{ $likes }}">{{ number_format($likes) }}</span>
    @if($member && (!$own || $note->viewer_likes))
            </button>
        </form>
    @elseif($own)
        </span>
    @else
        </a>
    @endif
@endif
