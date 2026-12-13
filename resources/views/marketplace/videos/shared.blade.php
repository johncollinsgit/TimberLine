@extends('marketplace.layout')
@section('title', $video->title)
@section('content')
<div class="page-shell watch-editor">
    <video style="display:block;background:#101712;width:100%;max-height:72dvh" controls playsinline preload="metadata" aria-label="{{ $video->title }}" poster="{{ route('marketplace.public.watch.shared', [$video->id, $key, 'poster']) }}" src="{{ route('marketplace.public.watch.shared', [$video->id, $key, 'film']) }}">
        @if($video->captions)<track kind="captions" label="English" srclang="en" default src="{{ route('marketplace.public.watch.shared', [$video->id, $key, 'captions']) }}">@endif
    </video>
    <h1>{{ $video->title }}</h1>
    <strong>{{ $video->maker->name }}</strong> · Unlisted
    @include('marketplace.videos.disclosures')
    <p class="preserve-lines">{{ $video->description }}</p>
</div>
@endsection
