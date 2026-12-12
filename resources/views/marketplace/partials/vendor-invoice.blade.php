@if($editable && ($vendor->status==='confirmed'|| ($vendor->status==='invited' && $vendor->accepted_at)) && $vendor->balanceCents()>0 && app(\App\Services\Marketplace\BoothInvoices::class)->enabled())
    @php($paymentsUrl=route('marketplace.public.organizer.payments',$market->id))
    @if(\App\Models\Marketplace\BoothInvoice::where('open_vendor',$vendor->id)->exists())
        <a href="{{ $paymentsUrl }}" class="text-link">View outstanding Square invoice</a>
    @elseif(app(\App\Services\Marketplace\BoothInvoices::class)->binding($market->id)?->payload['identity_id'] === $identity->id)
        <details>
            <summary>Invoice through Everbranch Pay</summary>
            <form action="{{ $paymentsUrl }}" method="post" class="stack">@csrf
                <input type="hidden" name="vendor_id" value="{{ $vendor->id }}">
                <input type="hidden" name="revision" value="{{ $vendor->revision }}">
                @if(config('marketplace.booth_deposits'))
                    <label>Optional deposit in dollars<input type="number" name="deposit" step=".01" min="0"></label>
                    <p>Set the balance due date before the hold expires. A deposit alone does not confirm a paid-in-full reservation.</p>
                @endif
                <label><input type="checkbox" name="consent" value="1" required> Create this invoice in my Square account and show it to this vendor in their private invitation.</label>
                <button class="button compact" name="action" value="issue">Create invoice</button>
            </form>
        </details>
    @else
        <a href="{{ $paymentsUrl }}" class="text-link">Manage booth payments</a>
    @endif
@endif
