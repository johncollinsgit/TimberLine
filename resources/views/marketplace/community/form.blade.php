<form class="stack community-form" method="post" action="{{ $replyTo ? route('marketplace.public.community.reply', $replyTo->id) : route('marketplace.public.community.store') }}" enctype="multipart/form-data">
    @csrf<input type="hidden" name="request_key" value="{{ old('request_key', (string) Str::uuid()) }}">
    @if($authors->count() > 1)
        <label>Post as<select name="actor">@foreach($authors as $key => $author)<option value="{{ $key }}" @selected(old('actor', $preferredActor ?? 'customer') === $key)>{{ $author['name'] }}</option>@endforeach</select></label>
    @else<input type="hidden" name="actor" value="{{ $authors->keys()->first() ?? 'customer' }}">@endif
    @unless(str_starts_with($preferredActor ?? '', 'market:'))<label>Public name <small>(for personal posts)</small><input name="public_name" maxlength="100" placeholder="Market member" value="{{ old('public_name') }}"></label>@endunless
    <label>{{ $replyTo ? 'Your comment' : 'Your post' }}<textarea name="body" rows="3" maxlength="3000">{{ old('body') }}</textarea></label>
    @unless($photoFirst ?? false)<details @if($errors->hasAny(['photo', 'alt', 'feature_consent'])) open @endif><summary>Add a photo</summary>@endunless
        <label>Photo <small>(JPEG, PNG or WebP, up to 4 MB)</small><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
        <label>Describe your photo<input name="alt" maxlength="200" value="{{ old('alt') }}"></label>
        <label class="check"><input type="checkbox" name="feature_consent" value="1" @checked(old('feature_consent'))> Allow Markets &amp; Makers to feature this photo in its public featured gallery. You can withdraw permission at any time.</label>
    @unless($photoFirst ?? false)</details>@endunless
    <p class="fine-print">Approved posts, comments and attachments are public. For a personal post, leave the public name blank to appear as Market member.</p>
    <button class="button">{{ $replyTo ? 'Submit comment' : 'Submit post' }}</button>
</form>
