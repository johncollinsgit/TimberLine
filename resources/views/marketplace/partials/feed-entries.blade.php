@foreach($posts as $post)
    @if($post['kind'] === 'community')
        @include('marketplace.community.entry', ['entry' => $post['record'], 'viewer' => $identity])
    @else
        @include('marketplace.partials.feed-post', $post)
    @endif
    @if($showWelcome && $loop->iteration === min(3, $loop->count))
        @include('marketplace.partials.welcome')
    @endif
    @if($invitation && $loop->iteration === $invitation['after'])
        @include('marketplace.partials.maker-invitation')
    @endif
@endforeach
