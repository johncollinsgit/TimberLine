@php
    $thanks = $writingForShop && isset($neighbor);
    $past = !$writingForShop && $event->ends_at->isPast();
    $formats = ['update' => 'Quick post'];
    if ($writingForShop) {
        $formats['journal'] = 'Studio journal';
    } elseif ($past) {
        $formats = ['recap' => 'Market recap'];
    } elseif ($vendors->isNotEmpty()) {
        $formats = ['introduction' => 'Meet a maker'] + $formats;
    }
    $scope = $viewer->id.'-'.($writingForShop ? 'shop-'.$maker->id : 'event-'.$event->id).($thanks ? '-thanks-'.$neighbor->id : '');
    $retry = old('draft_scope') === $scope;
    $prior = fn ($key, $fallback = '') => $retry && is_string(old($key)) ? old($key) : $fallback;
    $format = $prior('story_format', array_key_first($formats));
    $selectedMarket = $retry ? (int) $prior('market') : (int) ($market ?? 0);
    $key = $prior('request_key');
    $name = $writingForShop ? $maker->name : $event->name;
    $back = $writingForShop ? route('marketplace.public.maker.dashboard', $maker->id) : route('marketplace.public.organizer.dashboard', ['date' => $event->id, 'when' => $past ? 'past' : null]);
    $target = $writingForShop ? route('marketplace.public.maker.update.store', $maker->id) : route('marketplace.public.organizer.story.store', $event->id);
@endphp
<section class="studio-post">
    <header>
        <h1>{{ $thanks ? 'Thank a neighbor' : ($writingForShop ? 'New post' : ($past ? 'Market recap' : 'Market story')) }}</h1>
        <a class="studio-btn" href="{{ $back }}">{{ $writingForShop ? 'Home' : 'Dashboard' }}</a>
    </header>
    <form method="post" action="{{ $target }}" enctype="multipart/form-data" data-studio-post @if($retry) data-retry @endif>
        @csrf
        <input type="hidden" name="request_key" value="{{ Str::isUuid($key) ? $key : (string) Str::uuid() }}">
        <input type="hidden" name="draft_scope" value="{{ $scope }}">
        <div class="studio-paper">
            <small>Posting as</small>
            <strong>{{ $name }}</strong>
            @unless($writingForShop)<span>{{ $event->dateLabel() }}</span>@endunless
        </div>
        <div class="studio-fields">
            @if($thanks)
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
            <div class="studio-tools">
                <label class="studio-btn studio-choose">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="3"/><circle cx="8" cy="10" r="2"/><path d="m3 18 5-4 3 2 5-5 6 6"/></svg>
                    <span data-pick-label>Add photo</span>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="photo-rules">
                </label>
                @if($writingForShop && $studio && !$thanks)
                    <a class="studio-btn" href="{{ route('marketplace.public.maker.videos.new', $maker->id) }}">
                        <svg width="21" height="21" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" fill="none" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="14" height="12" rx="3"/><path d="m16 10 6-3v10l-6-3"/></svg>
                        <span>Create a Short</span>
                    </a>
                @endif
                <span class="sr-only" id="photo-rules">JPEG, PNG or WebP up to 4 MB</span>
            </div>
            <p data-resume role="status" hidden></p>
            <div class="studio-photo" data-photo-fields>
                <img data-photo-preview hidden alt="Selected photo">
                <label>Describe your photo<input name="alt" maxlength="200" value="{{ $prior('alt') }}" placeholder="What’s in the picture?"></label>
                <button type="button" class="studio-btn" data-remove-photo hidden>Remove photo</button>
            </div>
            @if(!$writingForShop && $vendors->isNotEmpty())
                <label>Maker<select name="vendor">
                    <option value="">Choose a maker</option>
                    @foreach($vendors as $vendorId => $vendor)
                        <option value="{{ $vendorId }}" @selected((int) $prior('vendor') === $vendorId)>{{ $vendor['name'] }}{{ !$past && $vendor['booth'] ? ' · '.$vendor['booth'] : '' }}</option>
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
            @if($writingForShop && !$thanks && ($products->isNotEmpty() || $events->isNotEmpty()))
                <div class="studio-picks">
                    @if($products->isNotEmpty())
                        <label>Link a product<select name="product">
                            <option value="">No product</option>
                            @foreach($products as $code => $product)
                                <option value="{{ $code }}" @selected($code === $prior('product'))>{{ $product['label'] }}</option>
                            @endforeach
                        </select></label>
                    @endif
                    @if($events->isNotEmpty())
                        <label>Link a market<select name="market">
                            <option value="">No market</option>
                            @foreach($events as $eventId => $date)
                                <option value="{{ $eventId }}" data-label="{{ $date['label'] }}" @selected($eventId === $selectedMarket)>{{ $date['option'] }}</option>
                            @endforeach
                        </select></label>
                        <small aria-live="polite" data-market-label>{{ $events->get($selectedMarket)['label'] ?? '' }}</small>
                    @endif
                </div>
            @endif
            <button class="button" type="submit">Submit for review</button>
            <small class="studio-help">Public once approved</small>
        </div>
    </form>
</section>
@push('scripts')
    @include('marketplace.community.story-draft')
@endpush
