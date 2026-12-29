<details class="story-compose" @if($errors->any() || $composePersonal) open @endif>
    <summary>
        <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="m16 4 4 4M4 16 17 3a2.8 2.8 0 0 1 4 4L8 20l-5 1z"/></svg>
        <span>Share a post or photo</span>
        <svg width="23" height="23" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="9" cy="9" r="2"/><path d="m3 17 5-4 4 3 5-6 4 5"/></svg>
    </summary>
    <div class="story-writing">
        @if($authors->except('customer')->isNotEmpty())
            <details class="story-identities" @unless($authors->has('customer')) open @endunless>
                <summary>Post for a shop or market</summary>
                @foreach($authors as $author)
                    @if($author['kind'] === 'maker')
                        <div>
                            <strong>{{ $author['name'] }}</strong>
                            <a href="{{ route('marketplace.public.maker.update', $author['maker_id']) }}">New post</a>
                            @if($storyStudios->has($author['maker_id']))
                                <a href="{{ route('marketplace.public.maker.videos.new', $author['maker_id']) }}">Add video</a>
                            @endif
                        </div>
                    @elseif($author['kind'] === 'market')
                        <div>
                            <strong>{{ $author['name'] }} · {{ $author['date'] }}</strong>
                            <a href="{{ route('marketplace.public.organizer.story', $author['market_id']) }}">Market story</a>
                        </div>
                    @endif
                @endforeach
            </details>
        @endif
        @if($authors->has('customer'))
            <details id="personal-post" @if($errors->any() || $composePersonal || $authors->count() === 1) open @endif>
                <summary>Personal post</summary>
                @include('marketplace.community.form', ['replyTo' => null, 'preferredActor' => 'customer', 'authors' => $authors->only('customer'), 'quickStory' => true])
            </details>
        @endif
    </div>
</details>
<dialog class="story-editor" aria-labelledby="story-editor-title">
    <header><h2 id="story-editor-title" tabindex="-1" autofocus>Create post</h2>
        <button type="button" aria-label="Close" data-close-editor>
            <svg viewBox="0 0 24 24" aria-hidden="true" width="22" height="22" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M6 18 18 6"/></svg>
        </button>
    </header>
</dialog>
