@foreach($cases as $case)
    @php($line = $order->lines->firstWhere('id', $case->subject_id))
    <section class="panel">
        <h3>Refund review · {{ $line->maker->name }} · {{ $line->title }}</h3>
        <p>{{ $case->payload['refund_uuid'] ? 'Merchandise' : 'Shipping' }} · {{ $case->payload['refund_id'] }}</p>
        @if($case->payload['statement_id'])
            <p>For an existing Stripe reversal, set <code>marketplace_recovery</code> to <code style="overflow-wrap:anywhere">{{ $case->uuid }}</code> in its metadata. We credit the amount Stripe confirms. Any remainder reduces future earnings.</p>
        @endif
        @if($canResolve)
            <form class="stack" method="post" action="{{ route('marketplace.operator.refund.recovery', $case->id) }}">
                @csrf
                <label>Reason
                    <select name="cause" required>
                        <option value="">Choose a reason</option>
                        <option value="buyer">Buyer cancellation</option>
                        <option value="marketplace">Marketplace covers processing costs</option>
                        @if($case->payload['receipt'])
                            <option value="unfulfilled">Maker could not fulfill · deduct verified card cost</option>
                            <option value="incorrect">Wrong item shipped · deduct verified card cost</option>
                        @endif
                    </select>
                </label>
                <label>Evidence<textarea name="evidence" minlength="12" maxlength="600" required></textarea></label>
                <button class="button compact">Reconcile refund</button>
            </form>
        @else
            <p>The marketplace owner can approve this adjustment.</p>
        @endif
    </section>
@endforeach
