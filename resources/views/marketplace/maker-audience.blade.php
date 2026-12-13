@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleBase'=>'/maker/'.$maker->id, 'consoleTab'=>'audience', 'consoleTitle'=>'Followers & messages'])
@section('title', 'Followers & messages')
@section('content')
<div class="page-shell narrow">
    <h1>Followers &amp; messages</h1>
    <section class="panel">
        <h2>{{ $count }} {{ Str::plural('follower', $count) }}</h2>
        <p>Followers can choose to share their community name with your shop.</p>
        @if($visible->isNotEmpty())
            <ul>@foreach($visible as $follower)<li>{{ $follower->public_name }}</li>@endforeach</ul>
            {{ $visible->links('marketplace.partials.pagination') }}
        @endif
    </section>
    <section class="panel">
        <h2>Private messages</h2>
        @forelse($threads as $thread)
            <p><a class="text-link" href="{{ route('marketplace.public.maker.conversation', [$maker->id, $thread->id]) }}">{{ $thread->public_name ?: 'Private shopper' }} · Conversation #{{ $thread->id }}</a> @if($thread->stopped_at)<small>Closed</small>@endif</p>
        @empty
            <p>When a follower sends your shop a private message, you can reply here.</p>
        @endforelse
        {{ $threads->links('marketplace.partials.pagination') }}
    </section>
</div>
@endsection
