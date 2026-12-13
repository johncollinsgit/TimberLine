@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleBase' => route('marketplace.operator.index'), 'consoleContext' => 'Marketplace operations'])
@section('title', 'Review event date')
@push('head') @vite('resources/js/marketplace-map.js') @endpush
@section('content')
<div class="page-shell"><a class="text-link" href="{{ route('marketplace.operator.markets.date-requests') }}">All date proposals</a>
    <h1>Review event date</h1><p class="preserve-lines">{{ $proposal->payload['context'] }}</p>
    @if(! $editingMarket->exists)<p>New dates start as drafts. Review the submitter’s organizer access separately.</p>@endif
    @if($editingMarket->exists)
        <p class="notice">Current venue: {{ $editingMarket->getOriginal('address') }}. For changes, review pickup tax details and notify external vendors directly. Registered makers and affected pickup buyers receive an inbox update.</p>
    @endif
    @include('marketplace.partials.market-form' , ['editingMarket' => $editingMarket])
    <form method="post" action="{{ route('marketplace.operator.markets.date-request.decline', $proposal->id) }}">@csrf
        <button class="button secondary">Decline proposal</button>
    </form>
</div>
@endsection
