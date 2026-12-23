@extends('marketplace.layout')
@section('title', 'My reviews')
@push('head')
    <link rel="stylesheet" href="/images/marketplace/basket/reviews.css">
@endpush
@section('content')
<div class="review-page review-history">
    <header>
        <h1>My reviews</h1>
        <a class="button secondary" href="{{ route('marketplace.public.account') }}#review-stamps">My Passport</a>
    </header>
    @forelse($reviews as $entry)
        @php
            ['order' => $order, 'line' => $line, 'review' => $review, 'stamp' => $stamp, 'canRevise' => $canRevise] = $entry;
        @endphp
        <article class="review-sheet">
            <div class="review-item">
                @include('marketplace.partials.sales-image', ['photo' => $order->itemPhoto($line) ?: $line->maker?->avatarUrl()])
                <div>
                    <h2>{{ $line->title }}</h2>
                    <small>{{ $line->maker ? $line->maker->name.' · ' : '' }}{{ $review->statusLabel() }}</small>
                </div>
            </div>
            <div class="review-history-actions">
                @if($stamp)
                    <span class="review-history-stamp">Stamp earned</span>
                @elseif($review->status === 'published' && $line->refunded_quantity >= $line->quantity)
                    <small>Stamp removed after full refund</small>
                @endif
                <a class="button {{ $canRevise ? '' : 'secondary' }}" href="{{ route('marketplace.public.reviews.show', [$order->id, $line->id, 'edit' => $canRevise ? 1 : null]) }}">{{ $canRevise ? 'Edit and resubmit' : 'View review' }}<span class="sr-only"> · {{ $line->title }}</span></a>
            </div>
        </article>
    @empty
        <section class="review-sheet">
            <p>No reviews yet.</p>
            <a class="button" href="{{ route('marketplace.public.account.orders') }}">View orders</a>
        </section>
    @endforelse
    @if($reviews->hasPages())
        <nav class="review-history-actions" aria-label="Review pages">
            @if($reviews->previousPageUrl())<a class="button secondary" href="{{ $reviews->previousPageUrl() }}">Newer reviews</a>@endif
            @if($reviews->nextPageUrl())<a class="button secondary" href="{{ $reviews->nextPageUrl() }}">Older reviews</a>@endif
        </nav>
    @endif
</div>
@endsection
