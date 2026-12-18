@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleContext' => 'Markets & Makers', 'consoleTab' => 'advertising', 'consoleTitle' => 'Advertising inquiries', 'consoleBase' => '/marketplace/operations'])
@section('title', 'Advertising inquiries')
@section('content')
<div class="page-shell"><h1 class="sr-only">Advertising inquiries</h1>
@php($preview = session('ad_preview'))
<details class="panel" @if($preview) open @endif>
    <summary>Check delivery and credits</summary>
    @if($preview)
        <div role="status">
            <strong>{{ $preview['name'] }} · &#36;{{ number_format($preview['price']/100, 2) }} practice placement</strong>
            <p>{{ number_format($preview['delivered']) }} views · {{ number_format($preview['target']) }} expected by now</p>
            @if($preview['credit'] === null)
                <p>{{ $preview['behind'] ? number_format($preview['behind']).' views behind pace' : 'On pace' }}. Check the credit on the final day.</p>
            @else
                <p>Suggested credit &#36;{{ number_format($preview['credit']/100, 2) }} · Net &#36;{{ number_format($preview['net']/100, 2) }}</p>
            @endif
        </div>
    @endif
    <form class="stack" method="post" action="{{ route('marketplace.operator.advertising.rehearse') }}">@csrf
        <input type="hidden" name="version" value="{{ $rateVersion }}">
        <label>Practice placement<select name="placement">
            @foreach($prices as $key => $price)
                <option value="{{ $key }}" @selected(($preview['placement'] ?? null) === $key)>{{ \App\Services\Marketplace\MarketplaceAdvertising::PLACEMENTS[$key] }} · &#36;{{ number_format($price/100, 2) }}</option>
            @endforeach
        </select></label>
        <label>Promised views<input name="promised" value="{{ $preview['promised'] ?? '' }}" type="number" min="1" max="1000000000" required></label>
        <label>Verified views so far<input name="delivered" value="{{ $preview['delivered'] ?? '' }}" type="number" min="0" max="1000000000" required></label>
        <label>Days completed<input name="elapsed" value="{{ $preview['elapsed'] ?? 1 }}" type="number" min="1" max="366" required></label>
        <label>Days booked<input name="duration" value="{{ $preview['duration'] ?? 1 }}" type="number" min="1" max="366" required></label>
        <p>Practice only. Credits reflect missed views. No money moves.</p>
        <button class="button secondary">Check delivery</button>
    </form>
</details>
@forelse($requests as $ad)
<details class="panel"><summary><strong>{{ $ad->title }}</strong> · {{ $ad->maker_name }} · {{ ucfirst($ad->status) }}</summary>
    @if($ad->placement === 'mondays' && $ad->status === 'reviewing')
        <a class="text-link" href="{{ route('marketplace.operator.campaigns', ['request_id' => $ad->id]) }}">Review Market Mondays placement</a>
    @endif
    <p>{{ \App\Services\Marketplace\MarketplaceAdvertising::PLACEMENTS[$ad->placement] }} · Requested {{ $ad->desired_start }} · Budget ${{ number_format($ad->budget_cents/100, 2) }}</p><p>{{ $ad->brief }}</p>
    @include('marketplace.partials.ad-balance', ['campaign' => $ad])
    <form class="stack" method="post" action="{{ route('marketplace.operator.advertising.review', $ad->id) }}">@csrf
        <label>Review status<select name="status">@foreach(['reviewing','declined','closed'] as $status)<option @selected($ad->status === $status)>{{ $status }}</option>@endforeach</select></label>
        <label>Response to maker<textarea name="response" maxlength="1500" required>{{ $ad->response }}</textarea></label><button class="button">Save response</button>
    </form>
    @if(isset(\App\Services\Marketplace\MarketplaceAdvertising::LOCAL_DESTINATIONS[$ad->placement]) && $ad->status === 'reviewing')
        @php($pilot = $pilots->get($ad->id))
        <details><summary>No-charge Local Ad · {{ \App\Services\Marketplace\MarketplaceAdvertising::LOCAL_DESTINATIONS[$ad->placement] }}</summary>
        @if($pilot)<p>{{ ucfirst($pilot->status) }} · {{ $pilot->starts_on }} through {{ $pilot->ends_on }}</p>
        @if(($pilot->approved_at && $pilot->starts_on <= now(config('marketplace.timezone'))->toDateString()) || $delivery->has($ad->id))
        <p>{{ number_format($delivery->get($ad->id)->views ?? 0) }} measured views · {{ number_format($delivery->get($ad->id)->clicks ?? 0) }} measured product clicks</p>@else<p>Delivery has not started.</p>@endif @endif
        @if($listings->get($ad->maker_id)?->isNotEmpty())
        <form class="stack" method="post" action="{{ route('marketplace.operator.advertising.propose', $ad->id) }}">@csrf
            <label>Approved product<select required name="listing_id">@foreach($listings[$ad->maker_id] as $item)<option value="{{ $item->id }}" @selected($pilot?->listing_id === $item->id)>{{ $item->title }}</option>@endforeach</select></label>
            <label>Headline<input required maxlength="100" name="headline" value="{{ $pilot?->headline }}"></label>
            <label>Ad copy<textarea required maxlength="260" name="copy">{{ $pilot?->copy }}</textarea></label>
            <label>First day (Eastern time)<input type="date" required name="starts_on" value="{{ $pilot?->starts_on }}"></label>
            <label>Last day (inclusive)<input type="date" required name="ends_on" value="{{ $pilot?->ends_on }}"></label>
            <p>The maker reviews the placement, product photo, wording, dates and $0 maximum charge. A revision pauses delivery until the maker approves it.</p>
            <button class="button">Send proposal for approval</button>
        </form>@else<p>This maker needs an approved marketplace product for this placement.</p>@endif</details>
    @endif
    @if(in_array($ad->status, ['reviewing','closed'], true))
    <details><summary>Record verified results</summary><p>Enter the complete report for one day. Saving the same date replaces that day’s figures. Leave unavailable values blank. This records delivery evidence only.</p>
    <form class="stack" method="post" action="{{ route('marketplace.operator.advertising.report', $ad->id) }}">@csrf
        <label>Report date<input type="date" name="report_date" required min="{{ $ad->desired_start }}" max="{{ now()->toDateString() }}"></label>
        <label>Source report or invoice reference<input name="evidence" required maxlength="240"></label>
        @foreach(['impressions' => 'Impressions', 'clicks' => 'Clicks', 'spend_cents' => 'Verified spend (USD cents)', 'attributed_sales_cents' => 'Attributed net merchandise sales (USD cents)'] as $key => $label)
        <label>{{ $label }}<input type="number" step="1" min="0" name="{{ $key }}"></label>@endforeach
        <button class="button secondary">Save daily results</button></form></details>@endif
</details>
@empty <p>No makers have requested advertising yet.</p> @endforelse
{{ $requests->links('marketplace.partials.pagination') }}</div>
@endsection
