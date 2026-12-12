@extends('marketplace.management-layout', ['consoleRole' => 'operator', 'consoleContext' => 'Markets & Makers', 'consoleTab' => 'advertising', 'consoleTitle' => 'Advertising inquiries', 'consoleBase' => '/marketplace/operations'])
@section('title', 'Advertising inquiries')
@section('content')
<div class="page-shell"><h1>Advertising inquiries</h1><p>Review requests and respond to makers. Record delivered results from verified campaign reports.</p>
@forelse($requests as $ad)
<details class="panel"><summary><strong>{{ $ad->title }}</strong> · {{ $ad->maker_name }} · {{ ucfirst($ad->status) }}</summary>
    @if($ad->placement === 'mondays' && $ad->status === 'reviewing')
        <a class="text-link" href="{{ route('marketplace.operator.campaigns', ['request_id' => $ad->id]) }}">Review Market Mondays placement</a>
    @endif
    <p>{{ \App\Services\Marketplace\MarketplaceAdvertising::PLACEMENTS[$ad->placement] }} · Requested {{ $ad->desired_start }} · Budget ${{ number_format($ad->budget_cents/100, 2) }}</p><p>{{ $ad->brief }}</p>
    <form class="stack" method="post" action="{{ route('marketplace.operator.advertising.review', $ad->id) }}">@csrf
        <label>Review status<select name="status">@foreach(['reviewing','declined','closed'] as $status)<option @selected($ad->status === $status)>{{ $status }}</option>@endforeach</select></label>
        <label>Response to maker<textarea name="response" maxlength="1500" required>{{ $ad->response }}</textarea></label><button class="button">Save response</button>
    </form>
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
