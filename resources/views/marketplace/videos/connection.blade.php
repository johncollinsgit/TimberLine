@extends('marketplace.layout')
@section('title', 'Everbranch Studio connection')
@section('content')
<div class="page-shell">
    <h1>Everbranch Studio connection</h1>
    @if($key)
        <p>Paste this connection key into the matching business in Everbranch Studio. It allows private draft uploads and channel statistics. @if(request()->boolean('submit_for_review'))You also enabled submissions for editorial review.@endif @if(request()->boolean('publish') && $key)Direct publishing requires an operator-trusted channel.@endif</p>
        <label>Connection key<input readonly value="{{ $key }}" autocomplete="off" spellcheck="false"></label>
    @else
        <p>The desktop connection has been revoked.</p>
    @endif
    <p><a class="text-link" href="{{ route('marketplace.public.maker.videos', $id) }}">Return to Maker Studio</a></p>
</div>
@endsection
