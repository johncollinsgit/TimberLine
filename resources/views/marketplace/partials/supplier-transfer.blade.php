@php($destination = \App\Services\Marketplace\MarketplaceSupplierTransfers::destination($statement))
@php($pending = \App\Services\Marketplace\MarketplaceSupplierTransfers::attempt($statement))
@if($destination && app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer(request()->user()))
    <form action="/marketplace/operations/statements" method="post" class="stack section-box">
        @csrf
        <input type="hidden" name="action" value="{{ $pending ? 'lookup' : 'transfer' }}">
        <input type="hidden" name="statement_id" value="{{ $statement->id }}">
        <input type="hidden" name="expected_cents" value="{{ $statement->amount_cents }}">
        <input type="hidden" name="destination" value="{{ $destination }}">
        @if($pending)
            <p>Transfer awaiting confirmation. Do not pay again. Check Stripe for the original transfer.</p>
            <button class="button compact">Check original transfer</button>
        @else
            <label class="check"><input type="checkbox" name="confirm_transfer" value="1" required>I verified {{ $statement->maker->name }}’s Stripe account ending in {{ substr($destination, -5) }}. Send the approved balance to this Stripe account.</label>
            <button class="button compact">Transfer {{ '$'.number_format($statement->amount_cents/100, 2) }} via Stripe</button>
        @endif
    </form>
@elseif($pending || $destination)
    <p>The marketplace owner must review this Stripe transfer. Do not make a separate payment.</p>
@else
    <form action="/marketplace/operations/statements" method="post" class="form-grid section-box">@csrf<input type="hidden" name="action" value="paid"><input type="hidden" name="statement_id" value="{{ $statement->id }}"><input type="hidden" name="expected_cents" value="{{ $statement->amount_cents }}"><label>Unique bank transfer reference<input name="bank_reference" required maxlength="160"></label><button class="button compact">Record ${{ number_format($statement->amount_cents/100,2) }} paid</button></form>
@endif
