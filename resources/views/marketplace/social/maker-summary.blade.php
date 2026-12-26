@php
    $circleMemberships=app(\App\Services\Marketplace\MakerCircles::class)->memberships('maker',$maker->id);
@endphp
<section class="mm-profile-panel" id="maker-community"><h2>Community</h2>
    @foreach($circleMemberships as $club)<p><a class="community-author" href="{{ route('marketplace.public.social.circle',$club->id) }}">{{ $club->name }}</a></p>@endforeach
    @if($supporters->isNotEmpty())<h3>Top Supporters</h3><ul>@foreach($supporters as $supporter)<li>@include('marketplace.social.supporter')</li>@endforeach</ul>@endif
    <a class="button secondary compact" href="{{ route('marketplace.public.social.profile',['maker',$maker->id]) }}">Explore {{ $maker->name }}’s community</a>
</section>
