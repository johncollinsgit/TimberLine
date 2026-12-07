@extends('marketplace.layout')
@section('title', $card['name'])
@section('content')
<div class="page-shell narrow">
    <a class="back-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">← {{ $maker->name }}</a>
    <article class="panel">
        @if(!empty($card['photo']))
            <img src="{{ route('marketplace.public.person.photo', [$maker->slug, $card['key']]) }}" width="128" height="128" alt="">
        @endif
        <h1>{{ $card['name'] }}</h1>
        <p>Maker at <a class="text-link" href="{{ route('marketplace.public.maker', $maker->slug) }}">{{ $maker->name }}</a></p>
        @if(filled($card['introduction']))<p class="preserve-lines">{{ $card['introduction'] }}</p>@endif
    </article>
</div>
@endsection
