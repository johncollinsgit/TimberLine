@php
    $chosenCover = $covers[old('cover_subject', $prefs?->cover_subject ?? 'ridge')] ?? $covers['ridge'];
    $previewName = old('public_name', $prefs?->public_name) ?: 'Your public name';
@endphp
<article class="studio-card profile-sample" aria-label="Profile preview" tabindex="-1">
    <img class="sample-cover" src="{{ $chosenCover['src'] }}" alt="" data-profile-cover>
    <div class="sample-content">
        <div class="sample-row">
            <span class="sample-avatar">
                <img data-profile-portrait alt="" @if($prefs?->public_portrait) src="data:image/jpeg;base64,{{ $prefs->public_portrait }}" @else hidden @endif>
                <span data-profile-initial @if($prefs?->public_portrait) hidden @endif>{{ mb_strtoupper(mb_substr($previewName, 0, 1)) }}</span>
            </span>
            <span data-profile-status>{{ $prefs?->discoverable ? 'Public' : 'Only you' }}</span>
            <button class="button secondary compact" type="button" data-profile-edit hidden>
                @include('marketplace.partials.maker-glyph', ['glyph'=>'pen']) Edit details
            </button>
        </div>
        <h3 data-profile-name>{{ $previewName }}</h3>
        <div class="sample-badges">
            @foreach($affiliations as $key => $role)
                <span data-profile-role="{{ $key }}" @if(!in_array($key,$shownRoles,true)) hidden @endif>
                    @include('marketplace.partials.maker-glyph', ['glyph'=>str_starts_with($key, 'maker:') ? 'markets' : 'pin'])
                    {{ $role['role'] }} · {{ $role['name'] }}
                </span>
            @endforeach
        </div>
        <div data-profile-town>{{ old('public_town', $choices['town'] ?? '') }}</div>
        <p data-profile-intro>{{ old('public_intro', $prefs?->public_intro) }}</p>
        <div class="sample-highlights">
            <span data-profile-pin hidden></span>
            @if($basketPreview ?? false)
                <span data-profile-section="share_top_eight" hidden>
                    @include('marketplace.partials.maker-glyph', ['glyph'=>'star'])
                    {{ $profilePicks->isEmpty() ? 'Top 8 · Add favorites to show them here' : 'Top 8 · '.$profilePicks->pluck('name')->join(', ') }}
                </span>
                <span data-profile-section="share_following" hidden>@include('marketplace.partials.maker-glyph', ['glyph'=>'markets']) Makers I follow</span>
            @endif
            <span data-profile-section="share_activity" hidden>@include('marketplace.partials.maker-glyph', ['glyph'=>'pickups']) Verified activity</span>
            <span data-profile-section="share_passport" hidden>@include('marketplace.partials.maker-glyph', ['glyph'=>'stamp']) Earned badges</span>
        </div>
    </div>
</article>
