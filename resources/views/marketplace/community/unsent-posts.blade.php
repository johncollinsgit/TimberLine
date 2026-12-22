@if($actors->count() > 1)
    <section class="studio-drafts" data-story-drafts="{{ $viewer->id }}" data-posted="{{ session('story_key') }}" aria-labelledby="unsent-posts" hidden>
        <header><h2 id="unsent-posts">Unsent posts</h2><small>This tab</small></header>
        <ul></ul>
        @foreach($actors as $actor)
            @continue($actor['kind'] === 'customer')
            @php
                $shop = $actor['kind'] === 'maker';
                $id = $shop ? $actor['maker_id'] : $actor['market_id'];
                $route = $shop ? 'marketplace.public.maker.update' : 'marketplace.public.organizer.story';
            @endphp
            <template data-workspace="{{ $shop ? 'shop' : 'event' }}-{{ $id }}">
                <li>
                    <div>
                        <strong>{{ $actor['name'] }}</strong>
                        @if(!$shop)<small>{{ $actor['short_date'] }}</small>@endif
                        <small data-draft-kind></small>
                    </div>
                    <a class="button" href="{{ route($route, $id, false) }}" aria-label="Continue draft for {{ $actor['name'] }}">Continue draft</a>
                </li>
            </template>
        @endforeach
    </section>
@endif
