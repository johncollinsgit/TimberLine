@php
    $amounts = $balance->payload;
    $dollars = static fn ($cents) => '$'.number_format($cents / 100, 2);
@endphp
<div class="call-note" style="display:grid;gap:6px">
    <strong>{{ \App\Services\Marketplace\BoothCancellation::LABELS[$balance->status] }} · {{ $dollars(match ($balance->status) { 'settled' => $amounts['refunded'], 'retain' => $amounts['paid'] - $amounts['refunded'], default => $amounts['remaining'] }) }}</strong>
    <p>Paid {{ $dollars($amounts['paid']) }} · Used {{ $dollars($amounts['used']) }} · Refunded {{ $dollars($amounts['refunded']) }}</p>
    @if($amounts['agreement'])
        <p>{{ $amounts['agreement']['policy'] }}</p>
    @else
        <p>Check the original booth agreement with the organizer.</p>
    @endif
    @if(!$staff && $balance->status === 'credit' && $amounts['remaining'] > 0)
        <p>{{ $vendor->maker_id ? 'Apply this credit on your next accepted booth offer with this organizer.' : 'Contact the organizer to arrange your next booking.' }}</p>
    @endif
</div>
@if($staff && in_array($balance->status,['refund','review'],true) && !$amounts['used'])
    @foreach(\App\Services\Marketplace\VendorDesk::METHODS as $code => $label)
        @php($external = collect($vendor->ledger)->where('method', $code)->sum(fn ($entry) => ($entry['kind'] === 'payment' ? 1 : -1) * $entry['cents']))
        @if($external > 0)
            <form method="post" class="stack" action="{{ route('marketplace.public.organizer.vendors.refunded', [$vendor->market_id, $vendor->id]) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $vendor->revision }}">
                <input type="hidden" name="method" value="{{ $code }}">
                <label>Refund reference<input name="reference" maxlength="120" required></label>
                <label class="check"><input type="checkbox" name="confirmed" value="1" required>I already returned {{ $dollars($external) }} by {{ strtolower($label) }}.</label>
                <button class="button compact">Record refund</button>
            </form>
        @endif
    @endforeach
@endif
