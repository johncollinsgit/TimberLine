@push('head')
<style>
.mm-covers{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(112px,100%),1fr));gap:15px}
.mm-covers label{position:relative;cursor:pointer;font-size:14px}
.mm-covers img{display:block;aspect-ratio:1.75;height:auto;width:100%;object-fit:cover;border-radius:3px;margin-bottom:5px}
.mm-covers input:checked+img{outline:3px solid #22573c;outline-offset:2px}
.mm-covers input{position:absolute;top:5px;left:5px;accent-color:#215337;height:20px!important;width:20px!important}
.mm-covers span{display:block;font-size:12px}
.mm-covers input:focus-visible+img{outline:3px dashed #b6601f;outline-offset:4px}
</style>
@endpush
<p>Keep your profile hidden while you edit.</p>
<label>Public introduction<textarea name="public_intro" rows="3" maxlength="280" placeholder="What do you look for on a market morning?">{{ old('public_intro', $prefs?->public_intro) }}</textarea></label>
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
<label>Community portrait <small>Optional square crop · JPEG, PNG or WebP, up to 4 MB</small>
    <input type="file" name="public_portrait" accept="image/jpeg,image/png,image/webp">
</label>
@if($prefs?->public_portrait)
    <img src="data:image/jpeg;base64,{{ $prefs->public_portrait }}" width="84" height="84" alt="Your community portrait">
    <label class="check"><input type="checkbox" name="remove_portrait" value="1"> Remove community portrait</label>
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
    <input type="hidden" name="edit_showcase" value="1">
    <input type="hidden" name="profile_revision" value="{{ old('profile_revision', $prefs?->profile_revision ?? 0) }}">
    <label>Public location (optional)
        <input name="public_town" maxlength="80" placeholder="City or region" value="{{ old('public_town', $choices['town'] ?? '') }}">
    </label>
    @if($affiliations->isNotEmpty())
        <fieldset>
            <legend>Verified roles on my profile</legend>
            @foreach($affiliations as $key => $role)
                <label class="check">
                    <input type="checkbox" name="affiliations[]" value="{{ $key }}" @checked(in_array($key, old('edit_showcase') ? (array)old('affiliations') : ($choices['affiliations'] ?? []), true))>
                    {{ $role['role'] }} · {{ $role['name'] }}
                </label>
            @endforeach
        </fieldset>
    @endif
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
                <label class="check">
                    <input type="checkbox" name="profile_posts[]" value="{{ $post->id }}" @checked(in_array($post->id, (array) (old('edit_showcase') ? old('profile_posts', []) : ($choices['posts'] ?? []))))>
                    {{ $post->published_at->format('M j') }} · {{ Str::limit($post->body ?: $post->photo?->alt, 60) }}
                </label>
            @endforeach
        </fieldset>
        @endif
    @endif
@endif
