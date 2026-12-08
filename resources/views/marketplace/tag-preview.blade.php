@extends('marketplace.layout')
@section('title', $card['label'])
@section('content')
<article class="page-shell narrow">
    <a class="back-link" href="{{ route('marketplace.public.watch.show', $video->id) }}">{{ $video->title }}</a>
    <h1>{{ $card['label'] }}</h1><p>{{ $card['variant'] }}</p>
    <a class="text-link" href="{{ route('marketplace.public.maker', $video->maker->slug) }}">{{ $video->maker->name }}</a>
    @if($viewer)<form method="post" action="{{ route('marketplace.public.watch.preview-save', [$video->id, $tag->id]) }}">@csrf
        <input type="hidden" name="selected" value="{{ $saved ? 0 : 1 }}">
        <button class="button">{{ $saved ? 'Remove from favorites' : 'Save product' }}</button>
    </form>@else<a class="button" href="{{ route('marketplace.public.account') }}">Sign in to save</a>@endif
</article>
@endsection
