@push('head')
<style>
.mm-showcase{position:relative;isolation:isolate;overflow:hidden;background:#f6f1e6;border-radius:16px 16px 3px 3px;color:#163f31;border:1px solid #e0dccf}
.mm-showcase .mm-scenery{display:block;width:100%;height:clamp(126px,21vw,245px);object-fit:cover;object-position:center}
.mm-portrait{display:grid;place-items:center;object-fit:cover;width:100px;height:100px;background:#194533;color:#fff8e5;border:5px solid #f6f1e6;border-radius:50%;font:50px Georgia,serif;margin-top:-55px;position:relative}
.mm-showcase .mm-caption{padding:0 clamp(18px,4vw,38px) 25px;overflow-wrap:anywhere}
.mm-caption h1{margin:10px 0 8px;font:500 clamp(30px,5.5vw,48px)/1.08 Georgia,serif;color:inherit}
.mm-caption p{white-space:pre-line;margin:8px 0;font-size:17px;max-width:54ch}
.mm-caption small{display:block;font-size:12px;margin-top:16px}
.mm-spotlight{display:flex;gap:18px;align-items:center;background:white;padding:16px;color:inherit;text-decoration:none;border:1px solid #dfdcd0;border-radius:4px;overflow-wrap:anywhere}
.mm-spotlight img{width:min(33%,165px);height:auto;object-fit:cover;aspect-ratio:1;border-radius:2px}
.mm-spotlight strong{display:block;margin:4px 0 12px;font:400 20px/1.36 Georgia,serif}
</style>
@endpush
@if($preview)
    <p role="status">Public view of your profile · <a class="text-link" href="{{ route('marketplace.public.social.hub') }}#preferences">Back to editing</a></p>
@endif
<header class="mm-showcase">
    <img class="mm-scenery" alt="{{ $backdrop['alt'] }}" src="{{ $backdrop['src'] }}">
    <div class="mm-caption">
        @if($person->public_portrait)
            <img class="mm-portrait" alt="" src="data:image/jpeg;base64,{{ $person->public_portrait }}">
        @else
            <span class="mm-portrait" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
        @endif
        <h1>{{ $name }}</h1>
        @if($person->public_intro)<p>{{ $person->public_intro }}</p>@endif
        @if($ownProfile && ! $preview)
            <div class="inline-actions">
                <a class="button compact" href="{{ route('marketplace.public.social.hub') }}#preferences">Edit my community profile</a>
                <a class="text-link" href="{{ route('marketplace.public.social.profile', [$kind, $target, 'visitor' => 1]) }}">View as a visitor</a>
            </div>
        @elseif(! $viewer)
            <div class="inline-actions">
                <a class="button compact" href="{{ route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'profile-'.$target]) }}">Sign in</a>
                <a class="text-link" href="{{ route('marketplace.public.social.hub') }}">Circles and friends</a>
            </div>
        @else
            <a class="text-link" href="{{ route('marketplace.public.social.hub') }}">Circles and friends</a>
        @endif
        @isset($backdrop['credit'])<small>Cover by <a href="{{ $backdrop['url'] }}">{{ $backdrop['credit'] }}</a></small>@endisset
    </div>
</header>
@if($highlight)
    <a class="mm-spotlight" href="{{ route('marketplace.public.community.permalink', $highlight->id) }}">
        @if($highlight->photo)<img src="{{ route('marketplace.public.community.photo', $highlight->id) }}" alt="{{ $highlight->photo->alt }}">@endif
        <span><small class="craft-kicker">Pinned by {{ $name }}</small>
        <strong>{{ Str::limit($highlight->body, 210) }}</strong><span class="text-link">Read the post and join in</span></span>
    </a>
@elseif($ownProfile && ! $preview)
    <p>Have a favorite market find? <a class="text-link" href="{{ route('marketplace.public.community.index') }}">Share a story</a> and pin it here once it’s published.</p>
@endif
