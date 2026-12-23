@extends('marketplace.layout')
@section('title', 'Discussion unavailable')
@section('content')
<div class="page-shell community-page story-thread">
    <section class="craft-empty discussion-unavailable" aria-labelledby="discussion-unavailable">
        <h1 id="discussion-unavailable">This discussion is unavailable</h1>
        <a class="button" href="{{ route('marketplace.public.stories', $position) }}#feed">{{ isset($position['feed']) ? 'Back to Following' : (($basketPreview ?? false) ? 'Back to Community' : 'Back to Stories') }}</a>
    </section>
</div>
@endsection
