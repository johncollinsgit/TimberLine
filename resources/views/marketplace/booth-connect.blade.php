@extends('marketplace.layout')
@section('title','Connect the market to Everbranch Pay')
@section('content')
<section class="page-shell narrow">
    <span class="eyebrow">Everbranch Pay</span>
    <h1>Where should booth fees go?</h1>
    <p>{{ $market->name }} · {{ $market->dateLabel() }}</p>
    <p>Use your verified organizer email. Choose your own payment location carefully. Published invoices stay with this merchant.</p>
    @forelse($tenants as $tenant)
        <article class="panel">
            <h2>{{ $tenant->name }}</h2>
            @foreach($locations[$tenant->id] as $location)
                <form method="post" class="stack">@csrf
                    <input type="hidden" name="tenant_id" value="{{ $tenant->id }}">
                    <input type="hidden" name="connection_id" value="{{ $location->id }}">
                    <label><input type="checkbox" name="consent" value="1" required> I authorize booth invoices at Square location {{ $location->provider_location_id }} for this market.</label>
                    <button class="button">Use this location</button>
                </form>
            @endforeach
            <form method="post" action="/pos/setup/square" class="stack">@csrf
                <input type="hidden" name="tenant_id" value="{{ $tenant->id }}">
                <input type="hidden" name="booth_invoices" value="1">
                @if(\App\Services\Marketplace\BoothFeeSandbox::enabled())
                    <label><input type="checkbox" name="booth_sandbox_fees" value="1"> Allow application fee testing in Square Sandbox</label>
                @endif
                <p>Square needs permission to manage invoice recipients, orders and invoices. After approval, return to your market to choose the verified location.</p>
                <button class="button secondary">Authorize Square invoicing</button>
            </form>
        </article>
    @empty<p>Sign into the Everbranch workspace that owns the market’s Square account.</p>@endforelse
</section>
@endsection
