@extends('marketplace.layout')
@section('title', 'Everbranch Studio connection')
@section('content')
<div class="page-shell">
    <h1>Everbranch Studio connection</h1>
    @if($key)
        <p>Paste this connection key into the matching business in Everbranch Studio. The key grants access to private video drafts and channel statistics.</p>
        <label>Connection key<input readonly value="{{ $key }}" autocomplete="off" spellcheck="false"></label>
    @else
        <p>The desktop connection has been revoked.</p>
    @endif
    <p><a class="text-link" href="{{ route('marketplace.public.maker.videos', $id) }}">Return to Maker Studio</a></p>
</div>
@endsection
