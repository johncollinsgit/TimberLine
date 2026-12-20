@php
    $editing = $editing ?? null;
    $restoring = $errors->listing->any() && (int) old('listing_id') === (int) $editing?->id;
    $value = fn ($key, $default = '') => $restoring ? (is_scalar(old($key)) ? old($key) : '') : $default;
    $selectedLocations = $restoring ? (array) old('pickup_location_ids', []) : ($editing?->pickup_location_ids ?? []);
    $photoHint = 'listing-photos-'.($editing?->id ?? 'new');
    [$photoErrors, $otherErrors] = collect($restoring ? $errors->listing->messages() : [])->partition(
        fn ($messages, $field) => $field === 'photos' || str_starts_with($field, 'photos.') || $field === 'image_urls'
    );
@endphp
<form action="/maker/{{ $maker->id }}/listings" method="post" enctype="multipart/form-data" class="form-grid">
    @csrf
    @if($editing)<input type="hidden" name="listing_id" value="{{ $editing->id }}">@endif
    @if($restoring)
        <div class="notice error full" role="alert">
            <strong>Check your listing before submitting it for review.</strong>
            @if($photoErrors->isNotEmpty())<a class="text-link" href="#{{ $photoHint }}-{{ $errors->listing->has('image_urls') ? 'links' : 'upload' }}">Review product photos</a>@endif
            @if($otherErrors->isNotEmpty())<ul>@foreach($otherErrors->flatten() as $message)<li>{{ $message }}</li>@endforeach</ul>@endif
            <p>If you selected files, choose them again before submitting.</p>
        </div>
    @endif
    <label>Product title<input name="title" value="{{ $value('title', $editing?->title) }}" required maxlength="160"></label>
    <label>Option / variant label<input name="variant_label" value="{{ $value('variant_label', $editing?->variant_label) }}" maxlength="160" placeholder="12 oz · Oat glaze"></label>
    <label>Category<input name="category" value="{{ $value('category', $editing?->category) }}" required maxlength="80" placeholder="Ceramics, Home & living, Pantry…"></label>
    <label>Retail price ($)<input type="number" name="price" value="{{ $value('price', $editing ? number_format($editing->price_cents/100, 2, '.', '') : '') }}" required min="0.01" step="0.01" max="99999.99" placeholder="32.00"></label>
    <label class="full">Tell the product’s story<textarea name="description" required maxlength="10000">{{ $value('description', $editing?->description) }}</textarea></label>
    <label>Product photos<input id="{{ $photoHint }}-upload" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="{{ $photoHint }}" @if($restoring && ($errors->listing->has('photos') || $errors->listing->has('photos.*'))) aria-invalid="true" @endif></label>
    <label>Or public HTTPS image URLs<textarea id="{{ $photoHint }}-links" name="image_urls" placeholder="One URL per line" aria-describedby="{{ $photoHint }}" @if($restoring && $errors->listing->has('image_urls')) aria-invalid="true" @endif>{{ $value('image_urls') }}</textarea></label>
    <div class="full" id="{{ $photoHint }}">
        <p class="fine-print">Add 1–6 photos using uploads or links. Upload JPG, PNG, or WebP files up to 8 MB each.@if($editing?->images) Leave both fields empty to keep your current photos. New photos replace the current set.@endif</p>
        @foreach($photoErrors->flatten() as $message)<p class="notice error">{{ $message }}</p>@endforeach
    </div>
    <label>Preparation / lead time<input name="lead_time" value="{{ $value('lead_time', $editing?->lead_time) }}" maxlength="160" placeholder="Ships in 2–3 business days"></label>
    <div class="stack">
        <label class="check"><input type="checkbox" name="shipping" value="1" @checked($value('shipping', $editing?->shipping))> Offer US shipping</label>
        @foreach($locations as $location)
            @continue(($studioPickup['pickup_id'] ?? null) === $location->id && ($studioPickup['listing_id'] ?? null) !== ($editing?->id ?? 0))
            <label class="check"><input type="checkbox" name="pickup_location_ids[]" value="{{ $location->id }}" @checked(in_array($location->id, $selectedLocations))> Pickup at {{ $location->name }}</label>
        @endforeach
    </div>
    <div class="full"><button class="button">{{ $editing ? 'Save changes for review' : 'Submit listing for review' }}</button><p class="fine-print">Photo, description, price, or delivery changes require a new review. Your existing paid orders keep their original terms.</p></div>
</form>
