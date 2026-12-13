@extends('marketplace.layout')
@section('title', 'Import from YouTube')
@push('head') @vite('resources/js/marketplace-videos.js') @endpush
@section('content')
<div class="page-shell mm-studio">
    <a class="studio-back" href="{{ route('marketplace.public.maker.videos', $maker->id) }}">← {{ $maker->name }} · Maker Studio</a>
    <h1>From YouTube</h1>
    <p>Choose public videos from your channel. We’ll bring over the details as private drafts. Attach the original or your <a class="text-link" href="https://support.google.com/youtube/answer/56100" target="_blank" rel="noopener noreferrer">YouTube Studio download</a> before submitting.</p>
    @if($films)
    <form method="post" class="studio-list">
        @csrf
        @foreach($films as $id => $film)
            <label class="studio-item studio-pick">
                <input type="checkbox" name="films[]" value="{{ $id }}" @checked(in_array($id, (array) old('films', [])))>
                <span><strong>{{ $film['title'] }}</strong><small>{{ $film['date'] }} · {{ intdiv($film['duration'],60) }}:{{ sprintf('%02d', $film['duration']%60) }}</small></span>
            </label>
        @endforeach
        <div class="studio-actions"><button class="button" type="submit">Add selected drafts</button></div>
    </form>
    @else
        <p class="panel">No new public videos found among your 50 most recent uploads.</p>
    @endif
</div>
@endsection
