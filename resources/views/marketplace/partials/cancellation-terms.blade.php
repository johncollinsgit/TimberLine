@php($cancellationTerms = app(\App\Services\Marketplace\MarketplaceCancellationTerms::class))
@if($maker->status === 'approved' && !request()->attributes->has('studio_maker') && $cancellationTerms->available())
    @php($receipt = $cancellationTerms->receipt($maker->id))
    <details class="ma-extra">
        <summary>Card cancellations · {{ $receipt ? 'Accepted' : 'Optional' }}</summary>
        <p>Version {{ $cancellationTerms::VERSION }} · Separate from your maker agreement.</p>
        <p>{{ $cancellationTerms::TEXT }}</p>
        @if($receipt)
            <p>Accepted {{ $receipt->created_at->copy()->timezone('America/New_York')->format('M j, Y g:i a T') }}</p>
        @else
            <form class="stack" method="post" action="{{ route('marketplace.public.maker.refund-terms', $maker->id) }}">
                @csrf
                <input type="hidden" name="digest" value="{{ $cancellationTerms->digest() }}">
                <label class="check"><input type="checkbox" name="accepted" value="1" required>I accept these cancellation terms for new orders.</label>
                <button class="button compact">Accept cancellation terms</button>
            </form>
        @endif
    </details>
@endif
