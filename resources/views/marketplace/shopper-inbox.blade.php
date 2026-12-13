@extends('marketplace.layout')
@section('title', 'Your messages')
@section('content')
<div class="page-shell narrow">
    <a class="back-link" href="{{ route('marketplace.public.account') }}">Your account</a>
    <h1>Your messages</h1>
    @forelse($threads as $thread)
        <p class="panel"><a class="text-link" href="{{ route('marketplace.public.account.maker-messages', $thread->maker_id) }}">{{ $thread->name }}</a> @if($thread->stopped_at)<small>Closed</small>@endif</p>
    @empty
        <p>You can start a private conversation with a maker you follow.</p>
        <a class="button secondary" href="{{ route('marketplace.public.account') }}#following">Your followed makers</a>
    @endforelse
    {{ $threads->links('marketplace.partials.pagination') }}
</div>
@endsection
