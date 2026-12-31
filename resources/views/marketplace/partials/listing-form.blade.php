@once
    @push('head')
        @vite('resources/js/marketplace-listing-photos.js')
    @endpush
@endonce
@php
    $editing = $editing ?? null;
    $privateDraft = $editing?->status === 'draft';
    $canDraft = !$editing || $privateDraft;
    $canDeferDelivery = in_array($maker->status, ['pending', 'approved'], true) && (!$editing || $editing->needsDeliverySetup());
    $restoring = $errors->listing->any() && (int) old('listing_id') === (int) $editing?->id;
    $value = fn ($key, $default = '') => $restoring ? (is_scalar(old($key)) ? old($key) : '') : $default;
    $selectedLocations = $restoring ? (array) old('pickup_location_ids', []) : ($editing?->pickup_location_ids ?? []);
    $photoHint = 'listing-photos-'.($editing?->id ?? 'new');
    $pickupOptions = $locations->reject(fn ($location) => ($studioPickup['pickup_id'] ?? null) === $location->id
        && ($studioPickup['listing_id'] ?? null) !== ($editing?->id ?? 0));
    [$photoErrors, $otherErrors] = collect($restoring ? $errors->listing->messages() : [])->partition(
        fn ($messages, $field) => $field === 'photos' || str_starts_with($field, 'photos.') || $field === 'image_urls'
    );
@endphp
<form action="/maker/{{ $maker->id }}/listings" method="post" enctype="multipart/form-data" class="form-grid listing-entry pe-form" @if($restoring) data-restore-listing @endif data-listing-entry @if(!$editing?->images) data-needs-photos @endif>
    @csrf
    @if($canDeferDelivery)<input type="hidden" name="defer_delivery" value="1">@endif
    @if($editing)
        <input type="hidden" name="listing_id" value="{{ $editing->id }}">
        @if($privateDraft)<input type="hidden" name="draft_revision" value="{{ $editing->revision }}">@endif
    @else
        <input type="hidden" name="submission_id" value="{{ $restoring && is_string(old('submission_id')) && Str::isUuid(old('submission_id')) ? old('submission_id') : (string) Str::uuid() }}">
        <input type="hidden" name="draft_request" value="{{ $restoring && is_string(old('draft_request')) && Str::isUuid(old('draft_request')) ? old('draft_request') : (string) Str::uuid() }}">
    @endif
    @if($restoring)
        <div class="notice error full" role="alert">
            <strong>Check your product</strong>
            @if($photoErrors->isNotEmpty())<a class="button secondary compact" href="#{{ $photoHint }}-{{ $errors->listing->has('image_urls') ? 'links' : 'upload' }}">Review product photos</a>@endif
            @if($otherErrors->isNotEmpty())<ul>@foreach($otherErrors->flatten() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
            <p>Reselect any new photos.</p>
        </div>
    @endif
    <div class="listing-media pe-gallery" data-listing-media>
        @php($photos = $editing?->editorImages() ?? [])
        <div class="pe-photo" @if(!$photos) hidden @endif>
            <img data-main-photo @if($photos) src="{{ \App\Services\Marketplace\SquarespaceWebsiteCatalog::thumbnail($photos[0]) }}" @endif alt="{{ $editing?->title ?: 'Product preview' }}" loading="lazy" referrerpolicy="no-referrer">
        </div>
        @if(count($photos) > 1)
            <div class="pe-gallery-strip" aria-label="Product photos">
                @foreach($photos as $photo)
                    <button type="button" aria-label="Show photo {{ $loop->iteration }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" data-show-photo>
                        @php($thumb = \App\Services\Marketplace\SquarespaceWebsiteCatalog::thumbnail($photo, true))
                        <img src="{{ \App\Services\Marketplace\SquarespaceWebsiteCatalog::thumbnail($photo) }}" @if($thumb !== $photo) srcset="{{ $thumb }} 1x" @endif alt="" width="48" height="48" loading="lazy" referrerpolicy="no-referrer">
                    </button>
                @endforeach
            </div>
        @endif
        <div class="listing-picks">
            <label class="listing-choose">
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m3 18 5-5 3 3 5-6 5 6"/></svg>
                {{ $editing?->images ? 'Replace photos' : 'Add photos' }}
                <input id="{{ $photoHint }}-upload" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="{{ $photoHint }}" @if($restoring && ($errors->listing->has('photos') || $errors->listing->has('photos.*'))) aria-invalid="true" @endif>
            </label>
            <label class="listing-choose listing-camera" hidden>
                <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6.5h4l2-3h6l2 3h4a1 1 0 0 1 1 1V20H2V7.5a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13" r="4"/></svg>
                Camera
                <input type="file" accept="image/jpeg,image/png,image/webp" capture="environment" aria-describedby="{{ $photoHint }}">
            </label>
        </div>
        <div class="listing-thumbs"></div>
        <small id="{{ $photoHint }}">{{ $editing?->images ? 'Saving replaces this set. ' : '' }}Up to 6 photos · 8 MB each</small>
        <details @if($restoring && (old('image_urls') || $errors->listing->has('image_urls'))) open @endif>
            <summary>Use photo links</summary>
            <label>Public HTTPS links (JPG, PNG or WebP)<textarea id="{{ $photoHint }}-links" name="image_urls" placeholder="One link per line" aria-describedby="{{ $photoHint }}" @if($restoring && $errors->listing->has('image_urls')) aria-invalid="true" @endif>{{ $value('image_urls') }}</textarea></label>
        </details>
        <span data-file-error role="alert"></span>
        @foreach($photoErrors->flatten() as $message)<p class="notice error">{{ $message }}</p>@endforeach
    </div>
    <div class="pe-fields">
        <label class="full">Product title<input name="title" value="{{ $value('title', $editing?->title) }}" required maxlength="160" placeholder="Speckled stoneware mug"></label>
        <label>Category<input name="category" value="{{ $value('category', $editing?->category) }}" required maxlength="80" placeholder="Ceramics"></label>
        <label class="full">Description<textarea name="description" required maxlength="10000" rows="2">{{ $value('description', $editing?->description) }}</textarea></label>
        <div class="pe-options">
            <label>Variant<input name="variant_label" value="{{ $value('variant_label', $editing?->variant_label) }}" maxlength="160" placeholder="12 oz · Oat glaze"></label>
            <label>Prep time<input name="lead_time" value="{{ $value('lead_time', $editing?->lead_time) }}" maxlength="160" placeholder="Ships in 2–3 business days"></label>
        </div>
        @if(!$editing || (!$editing->source_variant_id && !$editing->connection_id && !$editing->shopify_variant_gid
            && !$editing->shopify_product_gid && empty($shopifyBoundIds[$editing->id]) && !isset($squarespaceByListing[$editing->id])))
            @include('marketplace.partials.listing-variants')
        @endif
        @if($editing && isset($squarespaceByListing[$editing->id]))
            <p class="full fine-print">Keep the price and variant name the same as in Squarespace so we can verify this option before approval.</p>
        @endif
    </div>
    @include('marketplace.partials.listing-price')
    <div class="pe-delivery">
        <fieldset class="full listing-delivery" id="listing-delivery-{{ $editing?->id ?? 'new' }}" tabindex="-1">
            <legend>Pickup &amp; shipping</legend>
            <label class="check"><input type="checkbox" name="shipping" value="1" @checked($value('shipping', $editing?->shipping))> US shipping</label>
            @foreach($pickupOptions as $location)
                <label class="check"><input type="checkbox" name="pickup_location_ids[]" value="{{ $location->id }}" @checked(in_array($location->id, $selectedLocations))> Pickup at {{ $location->name }}</label>
            @endforeach
            @if(($basketPreview ?? false) && $pickupOptions->isEmpty())
                <div data-pickup-setup>
                    <small>No pickup locations available for this product.</small>
                    @if($canPlanMarkets)
                        <div class="ms-actions">
                            <a class="ms-link" href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'markets']) }}" target="_blank" rel="noopener">Find a market</a>
                            <a class="ms-link" href="{{ route('marketplace.public.maker.delivery', $maker->id) }}" target="_blank" rel="noopener">Delivery settings</a>
                        </div>
                    @else
                        <small>Ask the shop owner to check market dates and delivery settings.</small>
                    @endif
                    <button type="button" class="button secondary" data-check-pickup hidden>Check pickup locations</button>
                    <small role="status"></small>
                </div>
            @endif
        </fieldset>
        @if($editing && $canPlanMarkets && !$privateDraft)
            <a class="pe-settings" target="_blank" rel="noopener" href="{{ route('marketplace.public.maker.delivery', ['id' => $maker->id, 'step' => 'items', 'listing' => $editing->id]) }}">
                @include('marketplace.partials.maker-glyph', ['glyph'=>'orders'])
                Package &amp; pickup settings
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 18 18 6M6 6h12v12"/></svg>
            </a>
        @endif
    </div>
    <div class="full listing-save-actions">
        @if($canDraft)
            <div data-listing-save-feedback class="listing-save-feedback" role="alert" tabindex="-1" hidden>
                <strong></strong>
                <ul hidden></ul>
                <a data-listing-reopen href="{{ route('marketplace.public.maker.dashboard', ['id' => $maker->id, 'tab' => 'products']) }}" target="_blank" rel="noopener" class="button secondary compact" hidden>Open Products in a new tab</a>
                <a data-listing-sign-in href="{{ route('marketplace.public.account', ['role' => 'maker', 'maker' => $maker->slug]) }}" target="_blank" rel="noopener" class="button secondary compact" hidden>Sign in</a>
            </div>
            <p data-listing-save-progress role="status"></p>
        @endif
        @if($canDraft)
            <div class="full listing-draft-action">
                <button class="button secondary" type="submit" name="listing_action" value="draft" formnovalidate>Save private draft</button>
            </div>
        @endif
        <button class="button" type="submit" name="listing_action" value="submit" data-listing-save>{{ $canDeferDelivery ? 'Save product' : ($editing && !$privateDraft ? 'Save changes for review' : 'Submit listing for review') }}</button>
        @if($canDeferDelivery)<p class="fine-print">Private until you add delivery and we approve it.</p>
        @elseif($editing && !$privateDraft)<p class="fine-print">Changes go to review. Paid orders stay the same.</p>@endif
    </div>
</form>
