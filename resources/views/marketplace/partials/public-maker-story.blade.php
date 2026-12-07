@php($source = config('marketplace-makers.'.$maker->slug.'.source'))
<section class="mm-profile-panel" id="maker-story"><h2>About</h2>
    @if(Str::length($maker->story ?? '') > 220)<p class="preserve-lines">{{ $maker->story }}</p>@endif
    <dl>@foreach(\App\Services\Marketplace\MakerProfile::FIELDS as $field => $label)
        @if(filled($bio[$field] ?? null))<div><dt>{{ $label }}</dt><dd>{{ $bio[$field] }}</dd></div>@endif
    @endforeach</dl>
    @if($source)<a class="text-link" href="{{ $source['url'] }}">{{ $source['label'] }}</a>@endif
</section>
@if($businesses->isNotEmpty())
<section class="mm-profile-panel" id="maker-businesses"><h2>Businesses &amp; projects</h2>
    <div class="profile-businesses">@foreach($businesses as $business)
        <a href="{{ route('marketplace.public.maker', $business->slug) }}">
            @include('marketplace.partials.craft-avatar', ['maker' => $business])
            <span><strong>{{ $business->name }}</strong>@if($business->city)<small>{{ $business->city }}</small>@endif</span>
        </a>
    @endforeach</div>
</section>
@endif
