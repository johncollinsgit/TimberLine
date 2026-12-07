@extends('marketplace.layout')
@section('title', 'Your pickup requests')
@section('content')
<div class="page-shell narrow"><a class="back-link" href="{{ route('marketplace.public.account') }}">Your account</a><h1>Your pickup requests</h1>
@forelse($asks as $ask)
    <article class="panel"><h2>{{ $ask->offer->listing->title }}</h2><p>{{ $ask->quantity }} requested for {{ $ask->offer->market->name }}</p>
        <strong>{{ $ask->expires_at->isPast() && !$ask->checkout_id && in_array($ask->status,['pending','approved']) ? 'Expired' : ucfirst($ask->status) }}</strong>
        @if($ask->status === 'approved' && $ask->expires_at->isFuture() && !$ask->checkout_id)
            <p>Review the pickup terms and pay to reserve this item.</p>
            <a class="button" href="{{ route('marketplace.public.product', $ask->offer->listing->slug) }}">Review and reserve</a>
        @endif
    </article>
@empty<p>Your requests will appear here. A request does not take payment or hold stock.</p>@endforelse
{{ $asks->links('marketplace.partials.pagination') }}</div>
@endsection
