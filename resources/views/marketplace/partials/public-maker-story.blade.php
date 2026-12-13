@php($source = config('marketplace-makers.'.$maker->slug.'.source'))
<details class="mm-profile-panel" id="maker-story"><summary>About {{ $maker->name }}</summary>
    @if($storyImage = config('marketplace-makers.'.$maker->slug.'.story_image'))
        <figure class="maker-story-photo"><img src="{{ $storyImage['src'] }}" width="1280" height="964" alt="{{ $storyImage['caption'] }}" loading="lazy"><figcaption>{{ $storyImage['caption'] }}</figcaption></figure>
    @endif
    @if(filled($maker->story))<p class="preserve-lines">{{ $maker->story }}</p>@endif
    <dl>@foreach(\App\Services\Marketplace\MakerProfile::FIELDS as $field => $label)
        @if(filled($bio[$field] ?? null))<div><dt>{{ $label }}</dt><dd>{{ $bio[$field] }}</dd></div>@endif
    @endforeach</dl>
    @if($source)<a class="text-link" href="{{ $source['url'] }}">{{ $source['label'] }}</a>@endif
</details>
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
