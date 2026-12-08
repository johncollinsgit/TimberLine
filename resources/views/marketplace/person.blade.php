@extends('marketplace.layout')
@section('title', $card['name'])
@section('content')
<article class="mm-profile mm-person" aria-labelledby="person-name">
    <div class="mm-profile-panel">
        <div class="mm-person-identity">
            @if(!empty($card['photo']))
                <img class="mm-person-portrait" src="{{ route('marketplace.public.person.photo', [$maker->slug, $card['key']]) }}" width="96" height="96" alt="">
            @endif
            <div><h1 id="person-name">{{ $card['name'] }}</h1>
                <p>Maker at <a class="text-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">{{ $maker->name }}</a></p>
            </div>
        </div>
        @if(filled($card['introduction']))<p class="mm-person-intro preserve-lines">{{ $card['introduction'] }}</p>@endif
        <nav class="mm-person-links" aria-label="{{ $maker->name }} on Markets &amp; Makers">
            @if(app(\App\Services\Marketplace\MakerCommunity::class)->names('person',[$card['owner_id']])->isNotEmpty())
                <a class="button secondary" href="{{ route('marketplace.public.social.profile',['person',$card['owner_id']]) }}">Community profile</a>
            @endif
            <a class="button" href="{{ route('marketplace.public.maker', $maker->slug) }}">Visit maker page</a>
            <a class="button secondary" href="{{ route('marketplace.public.maker', ['slug' => $maker->slug, 'section' => 'products']) }}">Browse products</a>
        </nav>
    </div>
</article>
@endsection
