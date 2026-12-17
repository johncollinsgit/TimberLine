@extends('marketplace.management-layout', ['consoleRole'=>'maker', 'consoleContext'=>$maker->name, 'consoleTab'=>$tab, 'consoleBase'=>'/maker/'.$maker->id])
@section('title', $maker->name.' workspace')
@if(in_array($tab,['products','orders'],true))
@push('head')
<style>
.mh-main #new-product>summary{display:flex;align-items:center;justify-content:space-between;font-weight:600;font-size:16px;min-height:46px;cursor:pointer;list-style:none}
.mh-main #new-product>summary::-webkit-details-marker{display:none}
.mh-main #new-product>summary::after{content:'+';font-size:22px}
.mh-main #new-product[open]>summary::after{content:'−'}
.mh-main #new-product label{font-size:15px}
</style>
@endpush
@endif
@section('content')
@php($canPlanMarkets = app(\App\Services\Marketplace\MarketplaceAccess::class)->canPlanMarketDates(request(), $maker))
<div class="page-shell" data-maker-section="{{ $tab }}">
    @if($tab === 'home')
        @include('marketplace.partials.maker-home')
    @elseif($tab === 'more')
        @include('marketplace.partials.maker-more')
    @elseif($tab === 'agreements')
        <a class="text-link" href="{{ route('marketplace.public.fees') }}">Selling fees</a>
<section data-mm-pane id="agreements" class="panel"><h2>Your rate agreements</h2><p>Review and accept the terms that apply to your products. Marketplace-funded discounts preserve your agreed earnings. Your ordinary marketplace rate is {{ \App\Services\Marketplace\MarketplaceRates::labels()[$maker->hasRetailFeeBenefit() ? 'retail' : 'standard'] }}.</p>@foreach($agreements as $agreement)@php($accepted=\App\Models\Marketplace\RateAcceptance::where('maker_id',$maker->id)->where('rate_id',$agreement->id)->exists())<details @if(!$accepted) open @endif><summary>{{ $agreement->scope_key }} · {{ $agreement->label() }} · Version {{ $agreement->version }} {{ $accepted ? '· Accepted' : '· Acceptance needed' }}</summary><p class="preserve-lines">{{ $agreement->terms }}</p>@if(!$accepted)<form method="post" action="/maker/{{ $maker->id }}/rates" class="stack">@csrf<input type="hidden" name="rate_id" value="{{ $agreement->id }}"><label class="check"><input type="checkbox" name="accepted" value="1" required>I accept these supplier payment and marketplace fee terms.</label><button class="button compact">Accept agreement</button></form>@endif</details>@endforeach</section>
    @elseif($tab === 'connection')
<section data-mm-pane id="connection" class="panel">
<h2>{{ $maker->tenant_id ? 'Your Everbranch shop' : 'Connect your Everbranch shop' }}</h2>@if($maker->tenant_id)<p>Choose a collection from your website. Shoppers will see its current products, photos and prices here.</p><a class="button secondary" href="{{ rtrim(config('app.url'),'/') }}/marketplace/workspaces/{{ $maker->id }}#shop-collection">Choose or manage a collection</a>@else<p>Already have an Everbranch website? Connect a workspace you manage, then preview a collection in your maker shop.</p><form method="post" action="/maker/{{ $maker->id }}/connect">@csrf<button class="button secondary">Connect an Everbranch workspace</button></form>@endif
@unless($maker->hasRetailFeeBenefit()) @include('marketplace.partials.everbranch-deal') @endunless
</section>
    @elseif(in_array($tab, ['products', 'orders', 'customers', 'pickups', 'booth-fees'], true))
        @include('marketplace.partials.sales-navigation')
        @if($tab === 'products')
            @php($rateService=app(\App\Services\Marketplace\MarketplaceRates::class))
            @include('marketplace.partials.sales-products')
        @elseif($tab === 'booth-fees')
            @include('marketplace.partials.sales-fees')
        @elseif(in_array($tab, ['orders', 'pickups'], true))
            @include('marketplace.partials.sales-orders')
        @else
            @include('marketplace.partials.sales-customers')
        @endif
    @elseif($tab === 'earnings')
        <a class="text-link" href="?tab=agreements">Review selling terms</a>
<section data-mm-pane id="earnings" class="subsection"><h2>Your earnings</h2><div class="panel"><p>Eligible entries awaiting statement review <strong>${{ number_format($balance['eligible'] / 100, 2) }}</strong></p><p>Awaiting fulfillment or financial review <strong>${{ number_format($balance['pending'] / 100, 2) }}</strong></p><p class="help">These balances include live merchandise, shipping credits and refund adjustments. An operator approves the statement, pays through the bank and records the transfer reference below.</p></div><div class="data-table"><table><thead><tr><th>Statement</th><th>Amount</th><th>Status</th><th>Payment reference</th></tr></thead><tbody>@forelse($statements as $statement)<tr><td>{{ $statement->created_at->format('M j, Y') }}</td><td>${{ number_format($statement->amount_cents/100,2) }}</td><td>{{ ucfirst($statement->status) }}</td><td>{{ $statement->bank_reference ?: 'Not paid' }}</td></tr>@empty<tr><td colspan="4">Reviewed supplier statements appear here.</td></tr>@endforelse</tbody></table></div></section>
    @else
        @include('marketplace.partials.maker-business')
    @endif
</div>
@endsection
