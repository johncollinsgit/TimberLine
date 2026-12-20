@extends('marketplace.management-layout', ['consoleRole'=>'operator', 'consoleContext'=>$consoleBusinessName, 'consoleContextHint'=>$consoleBusinessHint, 'consoleTab'=>$tab, 'consoleBase'=>'/marketplace/operations'])
@section('title', 'Marketplace operations')
@section('content')
<div class="page-shell">
@switch($tab)
@case('overview')
@if(app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer(auth()->user()))<a class="button" href="{{ route('marketplace.operator.tr.claims') }}">Travelers Rest directory and claims</a>@endif
<a class="button" href="{{ route('marketplace.operator.hq') }}">Markets &amp; Makers HQ · Earnings, trends &amp; reports</a>
<span class="eyebrow">YOUR MARKETPLACE WORKSPACE</span><h1>Keep the good things moving.</h1>
<p>Review the next application, product or order. Bring the makers and their markets together.</p>
@php($nextTab = $makers->contains('status','pending') ? 'makers' : ($listings->contains('status','pending') ? 'listings' : 'orders'))
<section class="mm-next"><div><h2>{{ $nextTab==='makers' ? 'Meet your next maker.' : ($nextTab==='listings' ? 'A product is ready for review.' : 'Check the order queue.') }}</h2><p>Start with the work that needs a decision. Existing approvals and payment gates still apply.</p></div><a class="button" href="?tab={{ $nextTab }}">Open {{ $nextTab==='listings' ? 'products' : $nextTab }}</a></section>
<div class="mm-attention"><a href="?tab=makers&amp;status=pending"><strong>{{ $makers->where('status','pending')->count() }}</strong><span>Applications in the latest 100 makers</span></a><a href="?tab=listings&amp;status=pending"><strong>{{ $listings->where('status','pending')->count() }}</strong><span>Pending in the latest 100 products</span></a><a href="?tab=orders"><strong>{{ $orders->filter(fn($o)=>$o->review_required || !$o->shipping_allocated_at)->count() }}</strong><span>Need review/allocation in latest 50 orders, including tests</span></a></div>
<section class="panel"><h2>Launch the marketplace</h2><p>Check which shops can take payments and open the pilot when you’re ready.</p><a class="button" href="{{ route('marketplace.operator.launch') }}">Open launch controls</a> <a class="text-link" href="{{ route('marketplace.operator.sellers') }}">Seller readiness</a></section>
<details class="mm-readiness"><summary>Checkout readiness · {{ count($blockers) ? count($blockers).' checks need attention' : 'Configured checks pass' }}</summary>@if($blockers)<ul class="status-list">@foreach($blockers as $blocker)<li>{{ $blocker }}</li>@endforeach</ul>@else<p>All configured launch checks pass. Provider and device availability still apply.</p>@endif<a class="text-link" href="?tab=payments">Review payment setup</a></details>
@include('marketplace.partials.merchant-overview')
<div class="operator-grid"><section class="panel"><h2>Terms before every sale</h2><p>@php($feeLabels = \App\Services\Marketplace\MarketplaceRates::labels())Standard fee of {{ $feeLabels['standard'] }}, or {{ $feeLabels['retail'] }} with verified Retail. Native processing is {{ $feeLabels['processing'] }} per paid order. No listing or per-item fee.</p><a class="text-link" href="?tab=rates">Maker terms</a></section><section class="panel"><h2>Reviewed supplier payments</h2><p>Review fulfilled earnings, approve a statement, then send an approved Stripe transfer or record a verified bank payment.</p><a class="text-link" href="?tab=statements">Supplier statements</a></section></div>
<a href="{{ route('marketplace.operator.videos') }}">Review uploads and trusted publishers</a>
@break
@case('makers')
<section class="panel" id="plus-requests">
    <h2>Maker Plus invitation requests</h2>
    <p>Review the shop before starting a trial. Requesting an invitation never starts the {{ \App\Services\Marketplace\PilotPolicy::current()['trial_days'] }} days.</p>
    @forelse($plusRequests as $shop)
        <p><a class="text-link" href="{{ route('marketplace.operator.maker.detail',$shop->id) }}#maker-plus">{{ $shop->name }}</a>
            · Requested {{ \Illuminate\Support\Carbon::parse($shop->requested_at)->format('M j, Y') }}</p>
    @empty <p>No pending shop requests.</p>
    @endforelse
    {{ $plusRequests->links() }}
    @if($plusOrganizerRequests->total())
        <h3 id="plus-organizers">Organizer requests</h3>
        <p>These organizers asked about Maker Plus for their markets. Each shop owner requests their own trial.</p>
        @foreach($plusOrganizerRequests as $event)
            <p><strong>{{ $event->name }}</strong> · {{ $event->dateLabel() }}<br>
                {{ $event->requester }} · Requested {{ $event->requested_at->format('M j, Y') }}</p>
        @endforeach
        {{ $plusOrganizerRequests->links() }}
    @endif
</section>
@include('marketplace.partials.management-search', ['searchLabel'=>'makers', 'searchScope'=>'Latest 100 authorized makers; search filters the loaded directory.', 'searchStatuses'=>['pending'=>'Pending','approved'=>'Approved','suspended'=>'Suspended']])

<h2>People behind the goods.</h2><div class="dashboard-list">@forelse($makers as $maker)<details class="mm-record" data-mm-row data-mm-status="{{ $maker->status }}" data-mm-detail="maker-{{ $maker->id }}"><summary><span class="mm-record-copy"><strong>{{ $maker->name }}</strong><small>@if(filled($maker->city)){{ $maker->city }} · @endif{{ $maker->tenant_id ? 'Everbranch connected' : 'Standalone maker' }}</small></span><span class="badge">{{ $maker->status }}</span></summary><div class="mm-record-body"><section class="panel"><div class="heading-row"><h3><a data-mm-profile-link href="{{ '/marketplace/operations/makers/'.$maker->id.'?'.http_build_query(request()->only(['q','status','from','to','maker','customer','include_test','detail'])) }}">{{ $maker->name }}</a></h3><span class="badge">{{ $maker->status }}</span></div><p>@if(filled($maker->city)){{ $maker->city }}, SC · @endif{{ $maker->tenant_id ? 'Everbranch connected' : 'Standalone maker' }}</p><p class="preserve-lines">{{ $maker->story }}</p><form action="/marketplace/operations/makers/{{ $maker->id }}" method="post" class="inline-actions">@csrf<label>Status<select name="status">@foreach(['pending','approved','suspended'] as $status)<option @selected($maker->status===$status)>{{ $status }}</option>@endforeach</select></label><button class="button compact">Update maker</button></form></section></div></details>@empty<p>Maker applications will appear here.</p>@endforelse</div>
@break
@case('listings')
<section class="ms-directory ms-products">
    <div class="ms-title"><h1>Products</h1></div>
    <div class="ms-sheet">
        @include('marketplace.partials.sales-toolbar', [
            'label'=>'products', 'views'=>['pending'=>'Pending','approved'=>'Approved','paused'=>'Paused'],
            'sorts'=>['name-asc'=>'Title A–Z','name-desc'=>'Title Z–A','amount-desc'=>'Highest price','count-asc'=>'Lowest stock'],
            'columns'=>['Product / maker', 'Status', 'Inventory', 'Price']
        ])
        <div class="dashboard-list">
            @forelse($listings as $listing)
                @include('marketplace.partials.sales-listing', ['operator'=>true])
            @empty
                <p class="ms-message">No products to review.</p>
            @endforelse
        </div>
        <footer><span data-mm-count role="status"></span>Latest 100 authorized products. Approval verifies the maker’s accepted terms. Inventory shows the last confirmed units.</footer>
    </div>
</section>
@break
@case('rates')
<h2>Your rates. Clear agreements.</h2><p>Product overrides take priority over maker overrides, then the global default. Changes require maker acceptance and affect new checkout attempts. Existing orders keep their original amounts.</p><details class="panel"><summary>Create a new maker agreement</summary><div class="section-box"><form action="/marketplace/operations/rates" method="post" class="form-grid">@csrf<label>Apply to<select name="scope_key"><option disabled selected value="">Choose a maker or listing</option>@foreach($makers as $maker)<option value="maker:{{ $maker->id }}">Maker: {{ $maker->name }}</option>@endforeach @foreach($listings as $listing)<option value="listing:{{ $listing->id }}">Product: {{ $listing->title }} — {{ $listing->maker->name }}</option>@endforeach</select></label><label>Fee type<select name="kind"><option value="percentage">Percentage of merchandise</option><option value="fixed">Fixed dollars per unit</option></select></label><label>Percentage or dollar amount<input name="value" type="number" step="0.01" min="0" value="" required><span class="fine-print">Enter the negotiated percentage or fixed fee per unit.</span></label><label class="full">Agreement shown to the maker<textarea name="terms" required>Markets and Makers retains the stated marketplace fee from merchandise before marketplace-funded discounts. Standard processing is included. Shipping collected is passed through. No listing or monthly seller fees. Payments are reviewed after fulfillment; verified refunds adjust supplier earnings.</textarea></label><button class="button">Save new rate agreement</button></form></div></details><div class="data-table"><table><thead><tr><th>Scope</th><th>Version</th><th>Marketplace fee</th><th>Created</th></tr></thead><tbody>@foreach($rates as $rate)<tr><td>{{ $rate->scope_key }}</td><td>{{ $rate->version }}</td><td>{{ $rate->label() }}</td><td>{{ $rate->created_at->format('M j, Y g:i a') }}</td></tr>@endforeach</tbody></table></div>
@break
@case('payments')
@if($accounting ?? null)
    @include('marketplace.partials.operator-accounting')
@endif
@include('marketplace.partials.stripe-sandbox')
@include(config('marketplace.checkout_provider')==='everbranch' ? 'marketplace.partials.payment-settings-native' : 'marketplace.partials.payment-settings')
@break
@case('customers')
@include('marketplace.partials.operator-customers')
@break
@case('markets')
@include('marketplace.partials.operator-markets')
@break
@case('pickups')
@include('marketplace.partials.operator-pickups')
@break
@case('connections')
@include('marketplace.partials.operator-connections')
@break
@case('discounts')
<h2>Discounts and the makers behind every sale.</h2><p>Markets and Makers funds these promotions. Maker agreement earnings stay intact.</p>
@include('marketplace.partials.report-filters')
<div class="metric"><span>Merchandise discounts applied</span><strong>${{ number_format($metrics['discount_cents']/100,2) }}</strong></div>
<section class="panel">@include('marketplace.partials.maker-sales')</section><a class="button secondary" href="?tab=payments">Configure promotions and subsidy limits</a>
@break
@case('orders')
@php($unresolved = \App\Models\Marketplace\Checkout::where('provider','stripe')->whereNull('provider_session_ref')->where('failure_code','stripe_session_review')->where('status','unknown')->oldest('created_at')->limit(25)->get())
@if($unresolved->isNotEmpty())
    <section class="panel">
        <h2>Payment links needing review</h2>
        <p>Stock remains reserved. Match the checkout reference in the original Stripe account before releasing items or collecting another payment.</p>
        @foreach($unresolved as $attempt)
            <p>{{ $attempt->created_at->format('M j, Y H:i') }} &middot; {{ ($attempt->snapshot['merchant']['livemode'] ?? false) ? 'Live' : 'Test' }} &middot; <code style="overflow-wrap:anywhere">{{ $attempt->uuid }}</code></p>
        @endforeach
    </section>
@endif
@if($orders->count()===2000 && !$reportTruncated)<div class="notice">Latest 2,000 matching operational orders, including tests if selected. Narrow the report filters for a complete result.</div>@endif
@include('marketplace.partials.operator-orders')
@break
@case('statements')
@include('marketplace.partials.management-search', ['searchLabel'=>'statements', 'searchScope'=>'Latest 50 authorized statements. Recorded bank references are not automatic payouts.', 'searchStatuses'=>['review'=>'Review','approved'=>'Approved','sending'=>'Transfer pending','stopped'=>'Stopped','released'=>'Returned to earnings','transferred'=>'In transit','payout_failed'=>'Deposit failed','paid'=>'Payment recorded']])

<p><a class="button secondary" href="{{ route('marketplace.operator.channel-commissions') }}">Shopify channel commissions</a></p>
<h2>Maker payments</h2><p>Only fulfilled, reconciled earnings qualify. Record manual payments after the bank transfer.</p><section class="panel"><form action="/marketplace/operations/statements" method="post" class="form-grid">@csrf<input type="hidden" name="action" value="create"><label>Maker<select name="maker_id">@foreach($makers as $maker)<option value="{{ $maker->id }}">{{ $maker->name }}</option>@endforeach</select></label><button class="button compact">Prepare unpaid statement</button></form></section>@foreach($statements as $statement)
@php($deposit = \App\Services\Marketplace\MarketplaceSupplierTransfers::depositStatus($statement))
<details class="mm-record" data-mm-row data-mm-status="{{ $statement->status }}" data-mm-detail="statement-{{ $statement->id }}"><summary><span class="mm-record-copy"><strong>{{ $statement->maker->name }}</strong><small>{{ $statement->created_at->format('M j, Y') }}</small></span><span class="mm-record-meta">${{ number_format($statement->amount_cents/100,2) }}<span class="badge">{{ $deposit === 'review' ? ucfirst($statement->status) : ucfirst($deposit) }}</span></span></summary><div class="mm-record-body"><section class="panel"><div class="heading-row"><h3>{{ $statement->maker->name }}</h3><strong>${{ number_format($statement->amount_cents/100,2) }}</strong></div><p>{{ $statement->created_at->format('M j, Y') }} · <span class="badge">{{ $deposit === 'review' ? ucfirst($statement->status) : ucfirst($deposit) }}</span></p><div class="data-table"><table><thead><tr><th>Source</th><th>Type</th><th>Amount</th></tr></thead><tbody>@foreach($statement->entries as $entry)<tr><td>{{ $entry->source_key }}</td><td>{{ $entry->kind }}</td><td>${{ number_format($entry->amount_cents/100,2) }}</td></tr>@endforeach</tbody></table></div>@if($statement->status==='review')<form action="/marketplace/operations/statements" method="post" class="section-box">@csrf<input type="hidden" name="action" value="approve"><input type="hidden" name="statement_id" value="{{ $statement->id }}"><input type="hidden" name="expected_cents" value="{{ $statement->amount_cents }}"><button class="button compact">Approve reviewed amount</button></form>@elseif($statement->status==='approved')@include('marketplace.partials.supplier-transfer')@elseif($deposit === 'pending')
<p>Awaiting Stripe confirmation. Check the original transfer before taking any action.</p>
@elseif($statement->status === 'stopped')
@include('marketplace.partials.stopped-transfer')
@elseif($statement->status === 'released')
<p>Returned to unpaid earnings. No transfer was sent.</p>
@elseif($deposit === 'processing')
<p>Transferred to the maker’s Stripe balance. Bank deposit unconfirmed.</p>
@elseif($deposit === 'failed')
<p>Bank deposit failed. Check the maker’s Stripe payout and bank details before resuming.</p>
@else
<p>{{ $deposit === 'deposited' ? 'Deposited' : 'Paid' }} {{ $statement->paid_at?->format('M j, Y') }}</p>
@endif
@if($statement->bank_reference)<p>Reference {{ $statement->bank_reference }}</p>@endif</section></div></details>@endforeach
@break
@case('activity')
<h2>Connection and processing activity.</h2><p>Unknown provider operations require reconciliation. They are not automatically sent again.</p><div class="panel data-table"><table><thead><tr><th>Operation</th><th>Subject</th><th>Status</th><th>Request</th></tr></thead><tbody>@foreach($operations as $operation)<tr><td>{{ $operation->kind }}</td><td>{{ $operation->subject_id }}</td><td>{{ $operation->status }}</td><td class="mono">{{ $operation->uuid }}</td></tr>@endforeach</tbody></table></div><h3>Signed webhooks</h3><div class="panel data-table"><table><thead><tr><th>Topic</th><th>Status</th><th>Received</th><th></th></tr></thead><tbody>@foreach($events as $event)<tr><td>{{ $event->topic }}</td><td>{{ $event->status }}</td><td>{{ $event->created_at }}</td><td>@if($event->status!=='processed')<form action="/marketplace/operations/events/{{ $event->id }}" method="post">@csrf<button class="button compact secondary">Retry provider read</button></form>@endif</td></tr>@endforeach</tbody></table></div><h3>Native payment events</h3><div class="panel data-table"><table><thead><tr><th>Provider</th><th>Status</th><th>Issue</th><th>Received</th></tr></thead><tbody>@forelse($nativeEvents as $event)<tr><td>{{ $event->provider }}</td><td>{{ $event->status }}</td><td>{{ $event->failure_code }}</td><td>{{ $event->created_at }}</td></tr>@empty<tr><td colspan="4">No native payment events received.</td></tr>@endforelse</tbody></table></div><h3>Checkout attempts</h3><div class="panel data-table"><table><thead><tr><th>Provider</th><th>Status</th><th>Issue</th><th>Created</th></tr></thead><tbody>@foreach($attempts as $attempt)<tr><td>{{ $attempt->provider }}</td><td>{{ $attempt->status }}</td><td>{{ $attempt->failure_code }}</td><td>{{ $attempt->created_at }}</td></tr>@endforeach</tbody></table></div><p class="fine-print">Scheduled reconciliation checks payment status while checkout is disabled. An unknown payment must be confirmed before starting a replacement.</p><h3>Operator audit</h3><div class="panel data-table"><table><thead><tr><th>Action</th><th>Subject</th><th>Actor</th><th>Time</th></tr></thead><tbody>@foreach($audits as $audit)<tr><td>{{ $audit->action }}</td><td>{{ $audit->subject_id }}</td><td>{{ $audit->actor_user_id ? 'Staff '.$audit->actor_user_id : 'Maker account '.$audit->identity_id }}</td><td>{{ $audit->created_at }}</td></tr>@endforeach</tbody></table></div>
@break
@endswitch</div>
@endsection
