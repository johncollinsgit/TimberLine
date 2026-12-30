@if($welcome)
    @pushOnce('head', 'maker-welcome')
        <link rel="stylesheet" href="/images/marketplace/tent/welcome.css">
        @unless(request()->routeIs('marketplace.public.stories') && ($basketPreview ?? false))
            <script src="/images/marketplace/tent/welcome.js" defer></script>
        @endunless
    @endPushOnce
    <a class="founder-welcome" href="{{ $welcome['url'] }}"
       @if(!empty($isStoryFeed)) data-play-url="{{ $welcome['play'] }}" @endif
       @if(!empty($welcome['captions'])) data-story-captions="{{ $welcome['captions'] }}" @endif
       data-film="{{ $welcome['film'] }}" data-light="{{ $welcome['light'] }}" data-poster="{{ $welcome['photo'] }}">
        <img src="/images/marketplace/tent/john-welcome.jpg" width="68" height="58" alt="">
        <span><strong>John’s welcome</strong><small>Watch · {{ $welcome['runtime'] ?? '0:47' }}</small></span>
        <svg width="40" height="40" viewBox="0 0 40 40" fill="none" aria-hidden="true"><circle cx="20" cy="20" r="20" fill="#213e30"/><path d="M15 11.8a1 1 0 0 1 1.5-.9l13 8.2a1 1 0 0 1 0 1.8l-13 8.2a1 1 0 0 1-1.5-.9Z" fill="#fffdf6"/></svg>
    </a>
@endif
