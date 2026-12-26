<label>Public introduction<textarea name="public_intro" rows="3" maxlength="280" placeholder="What do you look for on a market morning?">{{ old('public_intro', $prefs?->public_intro) }}</textarea></label>
@if($basketPreview ?? false)
    <input type="hidden" name="edit_showcase" value="1">
    <input type="hidden" name="profile_revision" value="{{ old('profile_revision', $prefs?->profile_revision ?? 0) }}">
    <label>Public location (optional)
        <input name="public_town" maxlength="80" placeholder="City or region" value="{{ old('public_town', $choices['town'] ?? '') }}">
    </label>
@endif
<fieldset><legend>Choose your cover</legend>
    <div class="mm-covers">
    @foreach(['ridge' => 'Blue Ridge', 'ceramics' => 'Pottery', 'art-prints' => 'Printmaking', 'candles' => 'Candles'] + (($basketPreview ?? false) ? ['meadow' => 'Market day'] : []) as $key => $label)
        <label>
            <input type="radio" name="cover_subject" value="{{ $key }}" @checked(old('cover_subject', $prefs?->cover_subject ?? 'ridge') === $key)>
            <img src="{{ $covers[$key]['src'] }}" alt="{{ $covers[$key]['alt'] }}" loading="lazy">
            {{ $label }}
            @isset($covers[$key]['credit'])<span>By {{ $covers[$key]['credit'] }}</span>@endisset
        </label>
    @endforeach
    </div>
</fieldset>
<label>Community portrait <small>Square crop · JPEG, PNG or WebP up to 4 MB</small>
    <input type="file" name="public_portrait" accept="image/jpeg,image/png,image/webp">
</label>
@if($prefs?->public_portrait)
    <div class="mm-portrait">
        <img src="data:image/jpeg;base64,{{ $prefs->public_portrait }}" width="52" height="52" alt="Your community portrait">
        <x-marketplace.preference-switch name="remove_portrait" glyph="pen" label="Remove portrait on save" :checked="false" />
    </div>
@endif
<label>Pin a published post
    <select name="spotlight_id">
        <option value="">No pinned post</option>
        @foreach($highlights as $post)
            <option value="{{ $post->id }}" @selected((int) old('spotlight_id', $prefs?->spotlight_id) === (int) $post->id)>{{ $post->published_at?->format('M j') }} · {{ Str::limit($post->body, 60) }}</option>
        @endforeach
    </select>
    <small>Choose from your recent public posts. Circle posts and replies stay separate.</small>
</label>
@if($basketPreview ?? false)
    @if($highlights->isNotEmpty())
        <label>Product link on pinned post (optional)
            <input type="url" name="pinned_product" maxlength="500" placeholder="Paste a {{ $marketBrand::name() }} product link" value="{{ old('pinned_product', $pinnedProduct ? route('marketplace.public.product', $pinnedProduct->slug) : '') }}">
        </label>
        <a class="button secondary compact" href="{{ route('marketplace.public.community.mine') }}">Manage posts on my profile</a>
        @php($olderPosts = $highlights->whereNotIn('id', $choices['timeline'] ?? []))
        @if($olderPosts->isNotEmpty())
        <fieldset>
            <legend>Earlier posts</legend>
            <small>Choose up to 24 posts to add.</small>
            @foreach($olderPosts as $post)
                <x-marketplace.preference-switch name="profile_posts[]" :value="$post->id" glyph="pen"
                    :label="Str::limit($post->body ?: $post->photo?->alt, 60) ?: 'Photo post'" :hint="$post->published_at->format('M j, Y')"
                    :checked="in_array($post->id, (array) (old('edit_showcase') ? old('profile_posts', []) : ($choices['posts'] ?? [])))" />
            @endforeach
        </fieldset>
        @endif
    @endif
@endif
