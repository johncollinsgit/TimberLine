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
<p>Your public introduction and photo are separate from your private account details. You can save a draft by keeping your community profile hidden.</p>
<label>Public introduction<textarea name="public_intro" rows="3" maxlength="280" placeholder="What do you look for on a market morning?">{{ old('public_intro', $prefs?->public_intro) }}</textarea></label>
<fieldset><legend>Choose your cover</legend>
    <div class="mm-covers">
    @foreach(['ridge' => 'Blue Ridge', 'ceramics' => 'Pottery', 'art-prints' => 'Printmaking', 'candles' => 'Candles'] as $key => $label)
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
