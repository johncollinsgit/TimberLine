<p role="alert">{{ \App\Services\Marketplace\MarketplaceSupplierTransfers::stopReason($statement) }}</p>
@if(app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer(request()->user()))
<form action="/marketplace/operations/statements" method="post" class="stack section-box">
    @csrf
    <input type="hidden" name="action" value="release">
    <input type="hidden" name="statement_id" value="{{ $statement->id }}">
    <input type="hidden" name="expected_cents" value="{{ $statement->amount_cents }}">
    <p>After fixing the issue, check Stripe for an existing transfer. If none exists, these earnings return to the unpaid balance.</p>
    <button class="button compact">Check and return earnings</button>
</form>
@else
<p>The marketplace owner can return these earnings after checking Stripe.</p>
@endif
