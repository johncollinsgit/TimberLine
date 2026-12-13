@php
    $handoff = \App\Models\Marketplace\Operation::where('kind', \App\Services\Marketplace\ExternalOrderStores::DELIVERY)
        ->where('subject_id', $checkoutId)->get()->first(fn ($record) => (int) $record->payload['maker_id'] === (int) $makerId);
@endphp
@if($handoff)
    <p>Payment received · {{ match ($handoff->status) {
        'delivered', 'fulfilled' => 'Confirmed by the maker’s store',
        'confirming' => 'Confirming store delivery',
        'review' => 'Store delivery under review',
        default => 'Preparing for the maker',
    } }}</p>
@endif
