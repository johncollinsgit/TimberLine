@php($storyPosition = array_filter(['feed' => $following ? 'following' : null, 'posts' => $feedPage > 1 ? $feedPage : null, 'after' => $feedCursor]))
@foreach($posts as $post)
    @continue(($basketPreview ?? false) && $post['kind'] === 'video' && !$post['record']->isPlayable())
    @if($post['kind'] === 'community')
        @include('marketplace.community.entry', ['entry' => $post['record'], 'viewer' => $identity, 'isStoryFeed' => $basketPreview ?? false])
    @else
        @include('marketplace.partials.feed-post', $post + ['isStoryFeed' => $basketPreview ?? false])
    @endif
    @if(isset($localAd) && $loop->iteration === min(5, max(1, $loop->count - 1)))
        @include('marketplace.partials.local-ad', ['placement' => $localAd])
    @endif
    @if($invitation && $loop->iteration === $invitation['after'])
        @include('marketplace.partials.maker-invitation')
    @endif
@endforeach
