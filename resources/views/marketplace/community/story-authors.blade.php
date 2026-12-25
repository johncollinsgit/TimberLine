<div class="studio-authors">
    @foreach($authors as $author)
        @if($author['kind'] === 'maker')
            <a href="{{ route('marketplace.public.maker.update', $author['maker_id']) }}"><span>{{ $author['name'] }}</span><strong>New post</strong></a>
        @elseif($author['kind'] === 'market')
            <a href="{{ route('marketplace.public.organizer.story', $author['market_id']) }}"><span>{{ $author['name'] }} · {{ $author['date'] }}</span><strong>Market story</strong></a>
        @endif
    @endforeach
</div>
@if($authors->has('customer'))
    <details id="personal-post" @if($errors->any() || ($composePersonal ?? false)) open @endif><summary>Personal post</summary>
        @include('marketplace.community.form', ['replyTo' => null, 'preferredActor' => 'customer', 'authors' => $authors->only('customer'), 'photoFirst' => true])
    </details>
@endif
