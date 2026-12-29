@isset($storyPreviews)
    @php($preview = $storyPreviews->get($discussionKey))
    <div class="story-preview" data-story-preview="{{ $discussionKey }}"
        @if(str_starts_with($discussionKey, 'video-')) data-edition="{{ $record->revision }}" @endif
        @if(!$preview) hidden @endif>
        @if($preview)
            <a data-discuss-id="{{ $preview->id }}" href="{{ $preview->video_id ? \App\Services\Marketplace\VideoComments::discussionUrl($preview) : route('marketplace.public.community.permalink', $preview->id) }}">
                <span><small>Top comment</small><strong>{{ $preview->public_name }}</strong>
                    {{ Str::limit(Str::squish($preview->body ?: $preview->photo?->alt), 120, '…') }}</span>
                <b>Reply</b>
            </a>
        @endif
    </div>
@endisset
