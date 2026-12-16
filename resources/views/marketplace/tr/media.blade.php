@extends('marketplace.tr.layout')
@section('title','Market videos')
@section('body')
<form method="get" action="{{ $mediaUrl }}">
    @if($slug === null && ($isTr || $markets->count() > 1))
        @include('marketplace.tr.picker', ['chosen' => $selected?->id, 'field' => 'market'])
    @endif
    <label>Find a maker or video<input type="search" name="q" maxlength="100" value="{{ request('q') }}"></label>
    <button class="primary">Find videos</button>
    @if(request()->filled('q') || request()->filled('market'))
        <a class="outline" href="{{ $mediaUrl }}">{{ $isTr ? 'Reset to TR' : 'Clear filters' }}</a>
    @endif
</form>
@if($selected)
    <h3>{{ $slug === null ? $selected->name.' · ' : '' }}{{ $selected->starts_at->timezone($selected->timezone)->format('M j, Y') }}</h3>
@endif
@if($videos->isNotEmpty())
    <div class="films">
        @foreach($videos as $film)
            <article>
                @if($film->source_type !== \App\Models\Marketplace\MakerVideo::YOUTUBE)
                    <video aria-label="{{ $film->title }}" controls playsinline preload="none" poster="{{ route('marketplace.public.watch.poster',$film->id) }}" src="{{ route('marketplace.public.watch.file',$film->id) }}"></video>
                @endif
                <a href="{{ route('marketplace.public.watch.show',$film->id) }}">Watch {{ $film->title }}</a>
                <p><a href="{{ route('marketplace.public.maker', $film->maker->slug) }}">{{ $film->maker->name }}</a></p>
            </article>
        @endforeach
    </div>
@else
    <p>No public videos match this selection yet.</p>
@endif
@if($videos->previousPageUrl())<a class="outline" href="{{ $videos->previousPageUrl() }}">Previous</a>@endif
@if($videos->nextPageUrl())<a class="outline" href="{{ $videos->nextPageUrl() }}">More videos</a>@endif
<details>
    <summary>Share a market visit</summary>
    <p>In Video Studio, select the market and date you filmed. Public videos appear here after approval.</p>
    @forelse($studios as $maker)
        <a class="outline" href="{{ route('marketplace.public.maker.videos',$maker->id) }}">{{ $maker->name }} · Video Studio</a>
    @empty
        <a class="outline" href="{{ route('marketplace.public.account') }}">Maker account</a>
    @endforelse
</details>
@endsection
