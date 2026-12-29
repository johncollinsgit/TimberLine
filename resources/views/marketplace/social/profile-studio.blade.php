<section id="preferences" class="mm-preferences" data-network-panel aria-labelledby="profile-settings">
    <h2 id="profile-settings">Profile preview</h2>
    <form method="post" class="stack community-form" data-profile-form enctype="multipart/form-data" action="{{ route('marketplace.public.social.settings') }}">@csrf
        @if(request()->integer('return_circle') > 0)<input type="hidden" name="return_circle" value="{{ request()->integer('return_circle') }}">@endif
        <input type="hidden" name="share_activity" value="0">
        <div class="profile-grid" data-profile-main>
            <div class="profile-left">
                @include('marketplace.social.profile-card')
                <div class="studio-card studio-edit">
        <label>Public name
            <input name="public_name" maxlength="100" value="{{ old('public_name', $prefs?->public_name) }}"
                @error('public_name') aria-invalid="true" aria-describedby="name-error" @enderror>
        </label>
        @error('public_name')<small id="name-error">{{ $message }}</small>@enderror
        <details class="network-style" id="profile-details" @if($errors->hasAny(['public_intro', 'cover_subject', 'public_portrait', 'remove_portrait', 'spotlight_id', 'public_town', 'profile_posts', 'profile_posts.*', 'pinned_product'])) open @endif>
            <summary>@include('marketplace.partials.maker-glyph', ['glyph' => 'pen']) {{ ($basketPreview ?? false) ? 'Profile, photos & posts' : 'Photo, cover & introduction' }}</summary>
            <div class="stack">@include('marketplace.social.style-profile')</div>
        </details>
                </div>
            </div>
            <div class="studio-card studio-controls">
        <fieldset>
            <legend>On my profile</legend>
            <x-marketplace.preference-switch name="discoverable" glyph="customers"
                label="Public profile"
                hint="Anyone can find you and send friend requests."
                :checked="$selected('discoverable', $prefs?->discoverable)" />
            @if($basketPreview ?? false)
                <input type="hidden" name="edit_top_eight" value="1">
                <x-marketplace.preference-switch name="share_top_eight" glyph="star" label="My Top 8"
                    hint="Favorite makers only. Saved items stay private."
                    :checked="$selected('share_top_eight', $showTopEight)" />
                <x-marketplace.preference-switch name="share_following" glyph="markets" label="Makers I follow"
                    hint="Includes makers you follow later."
                    :checked="$selected('share_following', $showFollowing)" />
            @endif
            <x-marketplace.preference-switch name="share_activity" glyph="pickups" label="Verified activity"
                hint="Purchases, pickups and markets only. Spending stays private."
                :checked="$selected('share_activity', $prefs?->share_activity && $prefs?->activity_shared_at)" />
            <x-marketplace.preference-switch name="share_passport" glyph="stamp" label="Passport badges"
                hint="Only earned milestones. Your orders stay private."
                :checked="$selected('share_passport', $prefs?->share_passport)" />
            <div class="mm-preference-note mm-profile-hidden" role="status">
                @include('marketplace.partials.maker-glyph', ['glyph' => 'info'])
                Your profile is hidden. Passport badge sharing turns off when you save.
            </div>
        </fieldset>
            @if(($basketPreview ?? false) && $affiliations->isNotEmpty())
                <fieldset id="profile-roles">
                    <legend>Verified roles on my profile</legend>
                    <small>Selected roles appear on your public profile. Each shop or market page links back to you.</small>
                    @foreach($affiliations as $key => $role)
                        <x-marketplace.preference-switch name="affiliations[]" :value="$key"
                            :glyph="str_starts_with($key, 'maker:') ? 'markets' : 'pin'"
                            :label="$role['name']" :hint="$role['role']"
                            :checked="in_array($key, $shownRoles, true)" />
                    @endforeach
                </fieldset>
            @endif
            </div>
        </div>
        <div data-profile-settings class="profile-grid">
            <div class="studio-card">
            <fieldset>
                <legend>In-app notifications</legend>
                @foreach(['notify_friend' => ['customers', 'Accepted friendships'], 'notify_circle' => ['audience', 'Circle invitations and approvals'], 'notify_recommendation' => ['markets', 'Recommendations of my shop']] as $field => [$glyph, $label])
                    <x-marketplace.preference-switch :name="$field" :glyph="$glyph" :label="$label" :checked="$selected($field, $prefs?->$field ?? true)" />
                @endforeach
            </fieldset>
            </div>
            <div class="studio-card">
                <fieldset>
                    <legend>Privacy &amp; alerts</legend>
            <x-marketplace.preference-switch name="recognition" glyph="star" label="List me among Top Supporters"
                hint="Makers can show your public name even if your profile is hidden."
                :checked="$selected('recognition', $prefs?->recognition)" />
                </fieldset>
    <nav class="mm-preference-links" aria-label="More preferences">
        <a href="{{ route('marketplace.public.market-life') }}#passport">Private passport @include('marketplace.partials.maker-glyph', ['glyph' => 'next'])</a>
        <a href="{{ route('marketplace.public.market-life') }}#roundup">Weekly roundup @include('marketplace.partials.maker-glyph', ['glyph' => 'next'])</a>
    </nav>
            </div>
        </div>
        <div class="mm-preference-actions">
            <span data-changes role="status"></span>
            <button class="button" type="submit">Save preferences</button>
            <button class="button secondary" name="after" value="preview">Save and preview profile</button>
        </div>
    </form>
</section>
