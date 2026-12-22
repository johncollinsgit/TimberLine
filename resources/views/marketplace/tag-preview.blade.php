@extends('marketplace.layout')
@section('title', $card['label'])
@section('content')
<article class="page-shell narrow">
    <a class="button secondary compact" data-shop-origin href="{{ route('marketplace.public.watch.show', $video->id) }}">Back to video</a>
    <h1>{{ $card['label'] }}</h1><p>{{ $card['variant'] }}</p>
    <a class="text-link" href="{{ route('marketplace.public.maker', $video->maker->slug) }}">{{ $video->maker->name }}</a>
    @if($viewer)<form data-product-choice method="post" action="{{ route('marketplace.public.watch.preview-save', [$video->id, $tag->id]) }}">@csrf
        <input type="hidden" name="selected" value="{{ $saved ? 0 : 1 }}">
        <button class="button" aria-pressed="{{ $saved ? 'true' : 'false' }}" data-on="Remove from favorites" data-off="Save product">{{ $saved ? 'Remove from favorites' : 'Save product' }}</button>
        <small role="status"></small>
    </form>@else<a class="button" href="{{ route('marketplace.public.account') }}">Sign in to save</a>@endif
</article>
@endsection
