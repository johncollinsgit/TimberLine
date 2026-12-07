@extends('marketplace.layout')
@section('title', 'Market Feed')
@section('content')
<div class="page-shell narrow">
    <h1>Market Feed</h1>
    <p>Market announcements and maker lineups, newest first.</p>
    @forelse($updates as $update)
        @php
            $posted = $update->posted_at->timezone($update->timezone);
            $start = $update->starts_at->timezone($update->timezone);
        @endphp
        <article class="craft-post">
            <header>
                <span class="post-kind">{{ $update->maker_id ? 'Maker lineup' : 'Market listing' }}</span>
                <time class="fine-print" datetime="{{ $posted->toIso8601String() }}">{{ $posted->format('M j, Y') }}</time>
            </header>
            @if(!$update->maker_id && $update->image_url)
                <div class="post-media"><img src="{{ $update->image_url }}" alt="" loading="lazy"></div>
            @endif
            <div class="post-copy">
                <h2>@if($update->maker_id)<a class="text-link" href="{{ route('marketplace.public.maker', $update->maker_slug) }}">{{ $update->maker_name }}</a> at @endif{{ $update->name }}</h2>
                <p><time datetime="{{ $start->toIso8601String() }}">{{ $start->format('D, M j, Y · g:i a T') }}</time><br>{{ $update->address }}</p>
                @if(!$update->maker_id && $update->description)<p>{{ Str::limit($update->description, 240) }}</p>@endif
                @if($update->ends_at->isFuture())
                    <a class="post-action" href="{{ route('marketplace.public.markets', ['market' => $update->id]) }}#market-{{ $update->id }}">View market details <span aria-hidden="true">→</span></a>
                @endif
            </div>
        </article>
    @empty
        <div class="craft-empty">
            <h2>No market updates yet</h2>
            <p>Published market dates and updates to maker lineups will appear here.</p>
            <a class="button" href="{{ route('marketplace.public.shop') }}">Browse the shop</a>
        </div>
    @endforelse
    {{ $updates->links() }}
</div>
@endsection
