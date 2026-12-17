<link rel="stylesheet" href="/images/marketplace/tr/banner-editor.css?v=1">
<details class="customize-block banner-editor" data-banner-editor data-limit="{{ \App\Services\Marketplace\MarketBanners::LIMIT }}"
         @if($errors->has('banners*') || old('banner_count') !== null) open @endif>
    <summary><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m3 17 4-3 4 3 5-6 5 5"/></svg>Banner photos</summary>
    <div class="be-work" hidden>
        <div class="be-strip" role="group" aria-label="Photo order" data-thumbs>
            @foreach($brand['banners'] ?? [] as $photo)
                <button type="button" data-id="{{ $photo['id'] }}" data-x="{{ $photo['x'] }}" data-y="{{ $photo['y'] }}">
                    <img loading="lazy" src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}">
                </button>
            @endforeach
        </div>
        <div data-edit-photo hidden>
            <img loading="lazy" class="be-preview" alt="Selected banner crop">
            <label class="be-position">
                <span data-start>Top</span>
                <input type="range" min="0" max="100" step="1" value="50" data-focus aria-label="Crop position">
                <span data-end>Bottom</span>
            </label>
            <label class="be-caption">Photo description
                <input type="text" maxlength="160" autocomplete="off" placeholder="Describe the scene" data-description>
            </label>
            <div class="be-actions">
                <button type="button" data-earlier>Earlier</button>
                <button type="button" data-later>Later</button>
                <button type="button" data-remove-photo>Remove</button>
            </div>
        </div>
        <div class="be-controls">
            <label class="upload">
                <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" stroke="currentColor" stroke-width="2" fill="none"><path d="M12 4v16M4 12h16"/></svg>
                Add photos
                <input type="file" multiple accept="image/jpeg,image/png,image/webp" data-add-photos>
            </label>
            <button type="button" data-revert hidden>Undo edits</button>
        </div>
        <small role="status" data-banner-status>@if(old('banner_count') !== null)Photo changes weren’t saved. Select your photos again.@endif</small>
    </div>
    <noscript>Use a browser with JavaScript enabled to edit banner photos.</noscript>
</details>
<script src="/images/marketplace/tr/banner-editor.js?v=1" defer></script>
