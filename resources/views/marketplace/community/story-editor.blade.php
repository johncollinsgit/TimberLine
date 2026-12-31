@php
    $thanks = $writingForShop && isset($neighbor);
    $cancelled = !$writingForShop && $event->hasCancellationNotice;
    $past = !$writingForShop && !$event->ends_at->isFuture();
    $direct = !$writingForShop && !$revision && isset($introduction);
    $featured = $direct && !$past ? $vendors->get($introduction) : null;
    $formats = ['update' => 'Quick post'];
    if ($writingForShop) {
        $formats['journal'] = 'Studio journal';
    } elseif ($direct) {
        $formats = ['introduction' => 'Meet a maker'];
    } elseif ($past) {
        $formats = ['recap' => 'Market recap'];
    } elseif ($vendors->isNotEmpty()) {
        $formats = ['introduction' => 'Meet a maker'] + $formats;
    }
    $scope = $viewer->id.'-'.($writingForShop ? 'shop-'.$maker->id : 'event-'.$event->id).($thanks ? '-thanks-'.$neighbor->id : '');
    if ($direct) $scope .= '-introduce-'.$introduction;
    $welcomeCopy = $writingForShop && !$revision && !$thanks && !request()->filled('market') && request()->boolean('welcome')
        ? (\App\Services\Marketplace\MakerStudioKit::forOwner(request(), $maker)?->introduction
            ?? (app(\App\Services\Marketplace\MarketplaceAccess::class)->canPlanMarketDates(request(), $maker)
                ? app(\App\Services\Marketplace\ShopWindow::class)->introduction($maker) : null)) : null;
    if ($welcomeCopy) $scope .= '-welcome';
    $saved = $revision?->story_context ?? [];
    $version = $saved['version'] ?? 0;
    if ($revision) $scope .= '-edit-'.$revision->id.'-'.$version;
    $defaults = [
        'request_key' => $revision?->request_key, 'body' => $revision?->body ?? $welcomeCopy, 'heading' => $saved['title'] ?? null,
        'product' => $saved['product'] ?? null, 'market' => $saved['event'] ?? null, 'video_ref' => $saved['video_ref'] ?? null,
        'vendor' => $saved['vendor'] ?? null, 'story_format' => $saved['format'] ?? null,
    ];
    $retry = old('draft_scope') === $scope;
    $prior = fn ($key, $fallback = '') => $retry ? (is_string(old($key)) ? old($key) : '') : ($defaults[$key] ?? $fallback);
    $format = $prior('story_format', array_key_first($formats));
    if (!isset($formats[$format])) $format = array_key_first($formats);
    $recapSelected = $past ? array_map('strval', array_filter((array) ($retry ? old('vendors', []) : ($saved['vendors'] ?? [$saved['vendor'] ?? null])), 'is_scalar')) : [];
    $confirmedRecapCount = $past ? count(array_intersect($recapSelected, $vendors->keys()->all())) : 0;
    $recapLimit = \App\Services\Marketplace\StudioStories::RECAP_MAKER_LIMIT;
    $selectedMarket = (int) $prior('market', $market ?? 0);
    $selectedVideo = $prior('video_ref');
    $key = $prior('request_key');
    $name = $writingForShop ? $maker->name : $event->name;
    $back = $writingForShop ? route('marketplace.public.maker.dashboard', $maker->id) : route('marketplace.public.organizer.dashboard', ['date' => $event->id, 'when' => $past ? 'past' : null]);
    $target = $writingForShop ? route('marketplace.public.maker.update.store', $maker->id) : route('marketplace.public.organizer.story.store', $event->id);
@endphp
<section class="studio-post">
    <header>
        @if($revision)
            <h1>Edit post</h1>
            <a class="studio-btn" href="{{ route('marketplace.public.community.mine') }}">My posts</a>
        @elseif($direct)
            <h1>{{ $cancelled ? 'Market canceled' : 'Meet a maker' }}</h1>
            <a class="studio-btn" href="{{ $back }}">Dashboard</a>
        @else
            <h1>{{ $thanks ? 'Thank a neighbor' : ($writingForShop ? 'New post' : ($past && !$cancelled ? 'Market recap' : 'Market story')) }}</h1>
            @if($writingForShop)
                <a class="studio-btn" href="{{ \App\Services\Marketplace\MemberHome::current()?->homeLink ?? $back }}" data-member-home>Home</a>
            @else
                <a class="studio-btn" href="{{ $back }}">Dashboard</a>
            @endif
        @endif
    </header>
    @if($past && $cancelled)
        <p role="status">This market date was canceled.</p>
    @else
    <form method="post" action="{{ $target }}" enctype="multipart/form-data" data-studio-post @if($retry) data-retry @endif>
        @csrf
        @if($revision)
            <input type="hidden" name="edit_entry" value="{{ $revision->id }}">
            <input type="hidden" name="story_version" value="{{ $version }}">
        @endif
        <input type="hidden" name="request_key" value="{{ Str::isUuid($key) ? $key : (string) Str::uuid() }}">
        <input type="hidden" name="draft_scope" value="{{ $scope }}">
        <div class="studio-paper">
            <small>{{ $cancelled && !$direct ? 'Market canceled' : 'Posting as' }}</small>
            <strong>{{ $name }}</strong>
            @unless($writingForShop)<span>{{ $event->dateLabel() }}</span>@endunless
        </div>
        <div class="studio-fields">
            @if($direct)
                <input type="hidden" name="story_format" value="introduction">
                <input type="hidden" name="vendor" value="{{ $introduction }}">
                @if($featured)
                    <div class="studio-feature">
                        @if($featured['photo'])<img width="52" height="52" alt="" src="{{ $featured['photo'] }}">@endif
                        <div><strong>{{ $featured['name'] }}</strong>@if($featured['booth'])<small>{{ $featured['booth'] }}</small>@endif</div>
                    </div>
                @else
                    <strong role="status">{{ $event->hasCancellationNotice ? 'This market date was canceled.' : ($past ? 'This market has ended.' : 'This maker is no longer confirmed.') }}</strong>
                    <a class="studio-btn" href="{{ route('marketplace.public.organizer.story', $event->id) }}">{{ $past ? 'Write a recap' : ($vendors->isEmpty() ? 'Write a market update' : 'Choose another maker') }}</a>
                @endif
            @elseif($thanks)
                <input type="hidden" name="neighbor" value="{{ $neighbor->id }}">
                <a class="studio-btn" href="{{ route('marketplace.public.maker', $neighbor->slug) }}">Visit {{ $neighbor->name }}</a>
            @elseif(count($formats) > 1)
                <div class="studio-modes" role="radiogroup" aria-label="Post type">
                    @foreach($formats as $value => $label)
                        <label><input class="sr-only" type="radio" name="story_format" value="{{ $value }}" required @checked($value === $format)><span>{{ $label }}</span></label>
                    @endforeach
                </div>
            @else
                <input type="hidden" name="story_format" value="{{ array_key_first($formats) }}">
            @endif
            <p id="draft-status" data-resume role="status" hidden></p>
            @if($direct && !$featured)
                <label data-original hidden>Your draft<textarea name="body" readonly>{{ $prior('body') }}</textarea></label>
            @else
            @if($revision)
                @if($revision->photo)
                    <div class="studio-photo"><img src="{{ route('marketplace.public.community.photo', $revision->id) }}" alt="{{ $revision->photo->alt }}" data-kept-photo></div>
                @endif
            @else
                <input type="hidden" name="photo_expected" value="{{ $retry && old('photo_expected') === '1' ? '1' : '0' }}">
                <div class="studio-tools">
                    <label class="studio-btn studio-choose">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="3"/><circle cx="8" cy="10" r="2"/><path d="m3 18 5-4 3 2 5-5 6 6"/></svg>
                        <span data-pick-label>Add photo</span>
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="photo-rules">
                    </label>
                    <label class="studio-btn studio-choose" data-camera-tool hidden>
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6.5h4l2-3h6l2 3h4a1 1 0 0 1 1 1V20H2V7.5a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13" r="4"/></svg>
                        <span>Camera</span>
                        <input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" aria-describedby="photo-rules">
                    </label>
                    <button type="button" class="studio-btn" data-skip-photo hidden>Skip photo</button>
                    @if($writingForShop && $studio && !$thanks)
                        <a class="studio-btn" href="{{ route('marketplace.public.maker.videos.new', $maker->id) }}">
                            <svg width="21" height="21" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" fill="none" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="14" height="12" rx="3"/><path d="m16 10 6-3v10l-6-3"/></svg>
                            <span aria-hidden="true">Clip</span><span class="sr-only">Create a clip</span>
                        </a>
                    @endif
                    <span class="sr-only" id="photo-rules">JPEG, PNG or WebP up to 4 MB after preparation</span>
                </div>
                <div class="studio-photo" data-photo-fields>
                    <img data-photo-preview hidden alt="Selected photo">
                    <div class="studio-photo-details">
                        <label>Describe your photo<input name="alt" maxlength="200" value="{{ $prior('alt') }}" placeholder="What’s in the picture?"></label>
                        <button type="button" class="studio-btn" data-remove-photo hidden>Remove photo</button>
                    </div>
                </div>
            @endif
            @if(!$direct && $past && ($vendors->isNotEmpty() || $recapSelected))
                <details class="studio-recap-picker" data-recap-picker="{{ $recapLimit }}" @if($confirmedRecapCount !== count($recapSelected)) data-missing-makers @endif>
                    <summary>
                        <strong>Featured makers</strong>
                        <span data-recap-count aria-live="polite">{{ $confirmedRecapCount ? $confirmedRecapCount.' selected' : 'Optional' }}</span>
                        <svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4 8 8 8 8-8"/></svg>
                    </summary>
                    <div class="studio-recap-options">
                        @if($vendors->isNotEmpty())<small>Choose up to {{ $recapLimit }}.</small>@endif
                        @foreach($vendors as $vendorId => $vendor)
                            <label>
                                <input type="checkbox" name="vendors[]" data-recap-maker value="{{ $vendorId }}" @checked(in_array((string) $vendorId, $recapSelected, true))>
                                @if($vendor['photo'])<img src="{{ $vendor['photo'] }}" alt="" width="32" height="32" loading="lazy">@endif
                                <span>{{ $vendor['name'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </details>
            @elseif(!$direct && !$writingForShop && !$past && $vendors->isNotEmpty())
                <label>Maker<select name="vendor">
                    <option value="">Choose a maker</option>
                    @foreach($vendors as $vendorId => $vendor)
                        <option value="{{ $vendorId }}" @selected((int) $prior('vendor') === $vendorId)>{{ $vendor['name'] }}{{ $vendor['booth'] ? ' · '.$vendor['booth'] : '' }}</option>
                    @endforeach
                </select></label>
            @endif
            @if($writingForShop && !$thanks)
                <label data-heading>Journal title<input name="heading" maxlength="120" value="{{ $prior('heading') }}"></label>
            @endif
            <label>
                <span class="sr-only">Your update</span>
                <textarea name="body" rows="3" maxlength="{{ $writingForShop && !$thanks ? 12000 : 3000 }}" placeholder="{{ $thanks ? 'Who made your day?' : ($writingForShop ? 'What’s new in your studio?' : 'What would you like to share?') }}">{{ $prior('body', $thanks ? 'Thank you, '.$neighbor->name.'!' : '') }}</textarea>
            </label>
            @if($writingForShop && !$thanks && ($products->isNotEmpty() || $events->isNotEmpty() || $videos->isNotEmpty() || $selectedVideo))
                <div class="studio-picks">
                    @if($products->isNotEmpty())
                        <label data-product-fallback>Link a product<select name="product">
                            <option value="">No product</option>
                            @foreach($products as $code => $product)
                                <option value="{{ $code }}" @selected($code === $prior('product'))
                                    data-photo="{{ $product['photo'] ?? '' }}" data-price="{{ $product['price'] ?? '' }}"
                                    data-source="{{ $product['source'] ?? '' }}">{{ $product['label'] }}</option>
                            @endforeach
                        </select></label>
                        <button hidden class="studio-product-field" type="button" aria-haspopup="dialog" data-pick-product>
                            <span>Link a product</span>
                            <span class="studio-choice"><span data-choice-text>No product</span>
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                            </span>
                        </button>
                    @endif
                    @if($events->isNotEmpty())
                        <label data-market-picker>Link a market<select name="market">
                            <option value="">No market</option>
                            @foreach($events as $eventId => $date)
                                <option value="{{ $eventId }}" data-label="{{ $date['label'] }}" @selected($eventId === $selectedMarket)>{{ $date['option'] }}</option>
                            @endforeach
                        </select></label>
                        <small aria-live="polite" data-market-label>{{ $events->get($selectedMarket)['label'] ?? '' }}</small>
                    @endif
                    @if($videos->isNotEmpty() || $selectedVideo)
                        <label data-video-picker>Link a video<select name="video_ref">
                            <option value="">No video</option>
                            @if($selectedVideo && !$videos->has($selectedVideo))
                                <option value="{{ $selectedVideo }}" selected>Video unavailable</option>
                            @endif
                            @foreach($videos as $reference => $video)
                                <option value="{{ $reference }}" @selected($reference === $selectedVideo)>{{ $video->format === 'short' ? 'Clip' : 'Video' }} · {{ $video->title }}</option>
                            @endforeach
                        </select></label>
                    @endif
                </div>
            @endif
            @if($writingForShop && !$revision && ($canShareShop ?? false))
                @push('head')
                    <link rel="stylesheet" href="/images/marketplace/preferences.css">
                @endpush
                <x-marketplace.preference-switch name="share_shop" glyph="customers" :value="$maker->id"
                    label="Also show on my personal profile" :hint="'Posted by '.$maker->name"
                    :checked="$retry && (string) old('share_shop') === (string) $maker->id" />
            @elseif($writingForShop && !$revision && ($basketPreview ?? false))
                <a class="studio-btn" href="{{ route('marketplace.public.social.hub') }}#profile-roles">Link this shop to my profile</a>
            @endif
            @php($postNow = !$revision && \App\Services\Marketplace\CommunityPublishing::verified(request(), $viewer))
            <button class="button" type="submit">{{ $revision ? 'Save for review' : ($postNow ? 'Post' : 'Submit for review') }}</button>
            <small class="studio-help">{{ $postNow ? 'Public in Community. Flagged posts go to review.' : 'Public once approved' }}</small>
            @endif
        </div>
    </form>
    @endif
</section>
@if($writingForShop && !$thanks && $products->isNotEmpty())
    @include('marketplace.community.product-picker')
@endif
@push('scripts')
    @vite('resources/js/marketplace-story-draft.js')
@endpush
