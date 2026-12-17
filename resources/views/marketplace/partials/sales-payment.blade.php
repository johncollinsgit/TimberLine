<div class="mm-record-body">
<section class="panel">
<div class="heading-row">
<h3>{{ $order->number }} {{ $order->test_mode ? '· TEST ORDER' : '' }}</h3><strong>${{ number_format($order->total_cents/100,2) }}</strong></div>
<p>{{ $order->group_key }} · {{ $order->created_at->format('M j, Y') }} · {{ $order->customer['email'] ?? '' }}</p>@if($order->review_required)
<div class="notice error">Review needed: {{ $order->review_reason }}</div>
<form method="post" action="/marketplace/operations/orders/{{ $order->id }}" class="stack">
@csrf
<input type="hidden" name="action" value="review">
<label>Reviewed resolution<textarea name="reason" required minlength="12" placeholder="Record the provider evidence and the resolution, including any approved marketplace subsidy."></textarea></label>
<button class="button compact secondary">Record resolution</button>
</form>@endif
<div class="data-table"><table><thead><tr><th>Maker / item</th><th>Quantity</th><th>Supplier merchandise</th><th>Fulfillment</th></tr></thead><tbody>@foreach($order->lines as $line)<tr><td>{{ $line->maker->name }}
<p>{{ $line->title }}</p></td><td>{{ $line->quantity }}
<p>{{ $line->refunded_quantity }} refunded</p></td><td>${{ number_format($line->makerTotalCents()/100,2) }}</td><td>{{ $line->fulfillment_status }}</td></tr>@endforeach</tbody></table></div>@if(!$order->shipping_allocated_at)
<form action="/marketplace/operations/orders/{{ $order->id }}" method="post" class="stack section-box">
@csrf
<input type="hidden" name="action" value="shipping">
<h3>Allocate shipping credits</h3><p class="fine-print">Collected shipping: ${{ number_format($order->shipping_cents/100,2) }}. Assign it to the makers’ shipments. Free shipping needs an explicit marketplace credit or a reviewed zero-credit agreement.</p>@foreach($order->lines as $line)
<label>{{ $line->maker->name }} · {{ $line->title }} · Shipping credit ($)
<input name="credits[{{ $line->id }}]" type="number" min="0" step="0.01" value="0.00" required></label>@endforeach
<label>Additional marketplace-funded shipping credit ($)
<input name="subsidy_amount" type="number" value="0.00" step="0.01" min="0" required></label><label class="check">
<input name="subsidy_approved" type="checkbox" value="1">I approve the additional shipping cost for Markets and Makers.</label>
<button class="button compact">Confirm shipping allocation</button>
</form>@endif@foreach($order->shipping_refunds ?? [] as $refundGid=>$shippingRefund)@if($shippingRefund['status']==='review')
<form action="/marketplace/operations/orders/{{ $order->id }}" method="post" class="stack section-box">
@csrf
<input type="hidden" name="action" value="shipping_refund">
<input type="hidden" name="refund_gid" value="{{ $refundGid }}">
<h3>Review refunded shipping</h3>
<p>Verified shipping refund: ${{ number_format($shippingRefund['amount_cents']/100,2) }}. Allocate reversals to the original maker shipping credits, or explicitly absorb the cost.</p>@foreach($order->lines as $line)
<label>{{ $line->maker->name }} · {{ $line->title }} · Shipping credit reversal ($)
<input name="credits[{{ $line->id }}]" type="number" min="0" step="0.01" value="0.00" required></label>@endforeach
<label>Markets and Makers absorbs ($)
<input name="platform_cost" type="number" min="0" step="0.01" value="0.00" required></label>
<button class="button compact">Record shipping refund allocation</button>
</form>@endif @endforeach@if($order->group_key!=='shipping')
<details><summary>Update pickup instructions</summary>
<p>Save the replacement details shown to the customer and maker. A review hold remains until its resolution is recorded.</p>
<form method="post" action="/marketplace/operations/orders/{{ $order->id }}" class="stack">
@csrf
<input type="hidden" name="action" value="pickup_update">
@php($pickup=$order->pickupDetails())
<label>Pickup name
<input name="pickup_name" required value="{{ $pickup['name'] }}"></label>
<label>Address<textarea name="pickup_address" required>{{ $pickup['address'] }}</textarea></label>
<label>Instructions<textarea name="pickup_instructions" required>{{ $pickup['instructions'] }}</textarea></label>
<button class="button compact secondary">Save customer-visible pickup update</button>
</form></details>@endif
<details><summary>Customer and delivery details</summary>
<p>{{ $order->customer['email'] ?? '' }}</p><p class="preserve-lines">{{ implode("\n",array_filter($order->customer['shipping_address'] ?? [])) }}</p></details>

@include('marketplace.partials.operator-refunds')

<details><summary>Reconcile processing costs</summary>
<p>Record the processor’s actual expense separately from the seller fees fixed at checkout. Enter retained provider fees from the settlement report, including nonreturned fees after refunds.</p>
<form action="/marketplace/operations/orders/{{ $order->id }}" method="post" class="form-grid">
@csrf
<input type="hidden" name="action" value="cost">
<label>Actual net processing cost ($)
<input name="processing_cost" type="number" min="0" step="0.01" value="{{ $order->processing_cost_cents !== null ? number_format($order->processing_cost_cents/100,2,'.','') : '' }}" required></label>
<button class="button compact secondary">Record actual cost</button>
</form></details>
<form action="/marketplace/operations/orders/{{ $order->id }}" method="post" class="section-box">
@csrf
<input type="hidden" name="action" value="reconcile">
<button class="button compact secondary">Refresh original provider order</button>
</form>
</section></div>
