<form @if($replyTo) id="add-comment" tabindex="-1" @endif class="stack community-form" method="post" action="{{ $replyTo ? route('marketplace.public.community.reply', $replyTo->id) : route('marketplace.public.community.store') }}" enctype="multipart/form-data">
    @csrf<input type="hidden" name="request_key" value="{{ old('request_key', (string) Str::uuid()) }}">
    @if($authors->count() > 1)
        <label>Post as<select name="actor">@foreach($authors as $key => $author)<option value="{{ $key }}" @selected(old('actor', $preferredActor ?? 'customer') === $key)>{{ $author['name'] }}</option>@endforeach</select></label>
    @else<input type="hidden" name="actor" value="{{ $authors->keys()->first() ?? 'customer' }}">@endif
    @if($replyTo)
        @include('marketplace.community.reply-context')
        <label><span class="sr-only">Your comment</span><textarea name="body" rows="2" maxlength="3000" placeholder="Add a comment…">{{ old('body') }}</textarea></label>
        @if($circleName ?? null)
            <small>Commenting as {{ $circleName }}</small>
        @else
        @php($commentName = old('request_key') ? (is_string(old('public_name')) ? old('public_name') : '') : (isset($viewer) && $authors->has('customer') ? app(\App\Services\Marketplace\CommunityAuthors::class)->commentName($viewer) : ''))
        <details data-personal-name @if($errors->has('public_name') || old('public_name')) open @endif>
            <summary>@include('marketplace.partials.maker-glyph', ['glyph'=>'customers']) <span data-reply-name>{{ $commentName ?: 'Market member' }}</span></summary>
            <label>Optional name<input name="public_name" maxlength="100" placeholder="Market member" value="{{ $commentName }}"></label>
            @if($basketPreview ?? false)<small>Your profile name links to your profile. Clear it to appear as Market member.</small>@endif
        </details>
        @endif
    @else
        @php($profileName = ($basketPreview ?? false) && isset($viewer) && $authors->has('customer')
            ? app(\App\Services\Marketplace\MakerCommunity::class)->names('person', [$viewer->id])->get($viewer->id) : null)
        @unless(str_starts_with($preferredActor ?? '', 'market:'))
            @if(!empty($quickStory))
                <label class="writing-as">
                    <span class="writing-avatar"><svg width="23" height="23" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 7 0 0 1 16 0v2"/></svg></span>
                    <span>Public name<input name="public_name" maxlength="100" placeholder="Market member" value="{{ old('public_name', $profileName) }}"></span>
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="m16 4 4 4M4 16 17 3a2.8 2.8 0 0 1 4 4L8 20l-5 1z"/></svg>
                </label>
            @else
                <label>Public name <small>(for personal posts)</small><input name="public_name" maxlength="100" placeholder="Market member" value="{{ old('public_name', $profileName) }}"></label>
            @endif
        @endunless
        <label>@if(!empty($quickStory))<span class="sr-only">Your post</span>@else Your post @endif<textarea name="body" rows="3" maxlength="3000" @if(!empty($quickStory)) placeholder="What’s happening?" @endif>{{ old('body') }}</textarea></label>
    @endif
    @unless($photoFirst ?? false)<details @if($errors->hasAny(['photo', 'alt', 'feature_consent'])) open @endif><summary><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="3" width="18" height="18" rx="4"/><circle cx="9" cy="9" r="2"/><path d="m3 17 5-4 4 3 5-6 4 5"/></svg> Add a photo</summary>@endunless
        <label>Photo <small>(JPEG, PNG or WebP, up to 4 MB)</small><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
        <label>Describe your photo<input name="alt" maxlength="200" value="{{ old('alt') }}"></label>
        @unless($privateCircle ?? false)
            <label class="check"><input type="checkbox" name="feature_consent" value="1" @checked(old('feature_consent'))> Allow {{ $marketBrand::name() }} to feature this photo in its public gallery. You can withdraw permission at any time.</label>
        @endunless
    @unless($photoFirst ?? false)</details>@endunless
    @if($replyTo)
        <small>{{ ($privateCircle ?? false) ? 'Members only. The site owner can review flagged or reported comments.' : 'Anyone can see this comment.' }}</small>
    @else
        @if($profileName)
            <label class="check"><input type="checkbox" name="show_on_profile" value="1" @checked(!old('request_key') || old('show_on_profile'))> Show on my profile</label>
            <small>Public in Community. A different name keeps this post off your profile.</small>
        @else
            <p class="fine-print">{{ !empty($quickStory) ? 'Public in Community' : 'Public in Community. A blank personal name appears as Market member.' }}</p>
        @endif
    @endif
    <button class="button">{{ $replyTo ? (isset($question) ? 'Reply' : 'Comment') : 'Post' }}</button>
</form>
