@extends('marketplace.tr.layout')
@section('title','Market videos')
@section('body')
<form method="get">
@include('marketplace.tr.picker',['chosen'=>$selected?->id,'field'=>'market'])
<label>Find a maker or video<input type="search" name="q" maxlength="100" value="{{ request('q') }}"></label>
<button class="primary">Find videos</button> <a class="outline" href="{{ route('marketplace.public.tr.media') }}">Reset to TR</a>
</form>
<h3>{{ $selected?->name ?? 'Travelers Rest Farmers Market' }}</h3>
<div class="films">
@forelse($videos as $film)
<article>
@if($film->source_type!==\App\Models\Marketplace\MakerVideo::YOUTUBE)
<video controls playsinline preload="none" poster="{{ route('marketplace.public.watch.poster',$film->id) }}" src="{{ route('marketplace.public.watch.file',$film->id) }}"></video>
@endif
<a href="{{ route('marketplace.public.watch.show',$film->id) }}">Watch {{ $film->title }}</a><p>{{ $film->maker->name }}</p>
</article>
@empty
<p>No public videos match this selection yet.</p>
@endforelse</div>
@if($videos->previousPageUrl())<a href="{{ $videos->previousPageUrl() }}">Previous</a>@endif
@if($videos->nextPageUrl())<a href="{{ $videos->nextPageUrl() }}">More videos</a>@endif
<section><h3>Share a market visit</h3>
<p>In Video Studio, search for the market, select the date you filmed and submit your video. Public videos appear here after approval.</p>
@forelse($studios as $maker)
<a class="outline" href="{{ route('marketplace.public.maker.videos',$maker->id) }}">{{ $maker->name }} · Video Studio</a>
@empty
<a class="outline" href="{{ route('marketplace.public.account') }}">Maker account</a>
@endforelse</section>
@endsection
