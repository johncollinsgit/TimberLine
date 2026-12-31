@php
    $source = config('marketplace-makers.'.$maker->slug.'.source');
    $storyImage = config('marketplace-makers.'.$maker->slug.'.story_image');
    $showStory = filled($maker->story) && (filled($bio['practice'] ?? null) || mb_strlen($maker->story)>210);
    $moreFields = collect(\App\Services\Marketplace\MakerProfile::FIELDS)->filter(fn($label,$field) =>
        filled($bio[$field] ?? null) && ($field !== 'practice' || mb_strlen($bio[$field])>210));
@endphp
@if($source || $storyImage || $showStory || $moreFields->isNotEmpty())
<details class="mm-profile-panel" id="maker-story"><summary>About {{ $maker->name }}</summary>
    @if($storyImage)
        <figure class="maker-story-photo"><img src="{{ $storyImage['src'] }}" width="1280" height="964" alt="{{ $storyImage['caption'] }}" loading="lazy"><figcaption>{{ $storyImage['caption'] }}</figcaption></figure>
    @endif
    @if($showStory)<p class="preserve-lines">{{ $maker->story }}</p>@endif
    <dl>@foreach($moreFields as $field => $label)
        <div><dt>{{ $label }}</dt><dd>{{ $bio[$field] }}</dd></div>
    @endforeach</dl>
    @if($source)<a class="text-link" href="{{ $source['url'] }}">{{ $source['label'] }}</a>@endif
</details>
@endif
@if($businesses->isNotEmpty())
<section class="mm-profile-panel" id="maker-businesses"><h2>Businesses &amp; projects</h2>
    <div class="profile-businesses">@foreach($businesses as $business)
        <a href="{{ route('marketplace.public.maker', $business->slug) }}">
            @if($photo = app(\App\Services\Marketplace\MakerProfile::class)->coverImage($business))
                <img class="business-cover" src="{{ $photo }}" alt="" loading="lazy" width="160" height="100">
            @else
                @include('marketplace.partials.craft-avatar', ['maker' => $business])
            @endif
            <span><strong>{{ $business->name }}</strong>@if($business->city)<small>{{ $business->city }}</small>@endif</span>
        </a>
    @endforeach</div>
</section>
@endif
