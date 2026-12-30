@if(!empty($storyAction))
    @php
        $isDate = $storyAction['kind'] === 'date';
        $findTitle = $isDate ? $storyAction['market'] : $storyAction['label'];
        $saveLabel = $isDate ? 'Save date' : 'Save item';
        $savedUrl = $isDate ? route('marketplace.public.market-life') : route('marketplace.public.account.favorites', ['view' => 'saved']).'#saved-products';
        $savedList = $isDate ? 'My Markets' : 'saved products';
    @endphp
    <div class="story-find" data-story-find>
        <a class="story-find-link" href="{{ $storyAction['url'] }}">
            @if($isDate)
                <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round">
                    <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18m-13 5h3m3 0h2"/>
                </svg>
                <span><strong>{{ $findTitle }}</strong>{{ $storyAction['date'] }}
                    @if($storyAction['booth'])<b>{{ $storyAction['booth'] }}</b>@endif
                </span>
            @else
                @if(empty($storyAction['listing']) && !empty($storyAction['photo']))
                    <img src="{{ $storyAction['photo'] }}" alt="" width="58" height="58" loading="lazy" referrerpolicy="no-referrer">
                @endif
                <span>
                    @if(!empty($storyAction['listing']))
                        <strong>View product <span class="sr-only">{{ $findTitle }}</span></strong>
                    @else
                        <strong>{{ $findTitle }}</strong>
                        @if(isset($storyAction['price']))<b>{{ $storyAction['price'] }}</b>@endif
                    @endif
                    @if($rating = $storyAction['reviews'])
                        <span class="story-find-rating">{{ number_format($rating->stars, 1) }}/5 · {{ $rating->total }} verified {{ Str::plural('review', $rating->total) }}</span>
                    @endif
                </span>
            @endif
            @if(!$isDate && empty($storyAction['listing']))
                <span class="story-find-view">View product</span>
            @endif
        </a>
        @if($identity)
            @unless($storyAction['saved'])
                <form method="post" action="{{ $storyAction['save'] }}" data-story-save>
                    @csrf
                    @unless($isDate)<input type="hidden" name="selected" value="1">@endunless
                    @if($storyAction['kind'] === 'referral')<input type="hidden" name="from" value="product">@endif
                    <button type="submit" class="story-find-save" aria-label="{{ $saveLabel }} privately · {{ $findTitle }}">{{ $saveLabel }}</button>
                </form>
            @endunless
            <a class="story-find-save" href="{{ $savedUrl }}" data-story-saved @if(!$storyAction['saved']) hidden @endif
                aria-label="Saved privately · View {{ $savedList }}">Saved</a>
            <small role="status"></small>
        @elseif($storyAction['login'])
            <a class="story-find-save" href="{{ $storyAction['login'] }}" aria-label="Sign in to {{ Str::lower($saveLabel) }} privately · {{ $findTitle }}">{{ $saveLabel }}</a>
        @endif
    </div>
@endif
