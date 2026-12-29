@extends('marketplace.management-layout', [
    'consoleRole' => 'maker', 'consoleContext' => $maker->name, 'consoleBase' => route('marketplace.public.maker.dashboard', $maker->id),
    'consoleTab' => 'stats', 'consoleTitle' => 'Maker stats',
])
@section('title', 'Maker stats · '.$maker->name)
@section('content')
@php
    $money = fn ($cents) => '$'.number_format($cents / 100, 2);
    $current = $report['current'];
    $previous = $report['previous'];
    $peak = max(array_column($report['trend'], 'net_cents'));
@endphp
<div class="maker-stats">
    <header class="stats-heading">
        <div><h1>Maker stats</h1><p>{{ $maker->name }} · {{ $report['from']->format('M j') }}–{{ $report['as_of']->format('M j, Y') }}</p></div>
        <nav class="stats-period" aria-label="Reporting period">
            @foreach([7, 30, 90] as $period)
                <a href="{{ route('marketplace.public.maker.stats', ['id' => $maker->id, 'days' => $period]) }}" @if($days === $period) aria-current="page" @endif>{{ $period }} days</a>
            @endforeach
        </nav>
    </header>
    <p class="stats-context">Compared with {{ $report['previous_from']->format('M j') }}–{{ $report['from']->subDay()->format('M j, Y') }}. Today includes sales recorded through {{ $report['as_of']->format('g:i a T') }}.</p>
    <div class="stats-kpis">
        @foreach(['net_cents' => 'Net merchandise sales', 'orders' => 'Paid orders', 'units' => 'Items sold', 'refunded_units' => 'Refunded items'] as $key => $label)
            <div class="metric"><span>{{ $label }}</span><strong>{{ $key === 'net_cents' ? $money($current[$key]) : number_format($current[$key]) }}</strong><small>Previous {{ $key === 'net_cents' ? $money($previous[$key]) : number_format($previous[$key]) }}</small></div>
        @endforeach
    </div>
    <section class="panel">
        <h2>{{ $days === 90 ? 'Weekly' : 'Daily' }} net sales</h2>
        @if($peak > 0)
            <div class="stats-chart" aria-hidden="true">
                @foreach($report['trend'] as $bucket)
                    <span style="height: {{ round(100 * $bucket['net_cents'] / $peak, 2) }}%"></span>
                @endforeach
            </div>
            <div class="stats-axis" aria-hidden="true"><span>{{ $report['from']->format('M j') }}</span><span>{{ $report['as_of']->format('M j') }}</span></div>
        @else
            <p>No net merchandise sales for this period.</p>
        @endif
        <details class="stats-values">
            <summary>Sales by {{ $days === 90 ? 'week' : 'day' }}</summary>
            <table><thead><tr><th scope="col">Date</th><th scope="col">Net sales</th></tr></thead>
                <tbody>@foreach($report['trend'] as $bucket)
                    <tr><th scope="row">{{ $bucket['from']->format('M j') }}@if(!$bucket['from']->isSameDay($bucket['through']))–{{ $bucket['through']->format('M j') }}@endif</th><td>{{ $money($bucket['net_cents']) }}</td></tr>
                @endforeach</tbody>
            </table>
        </details>
    </section>
    <section class="panel stats-breakdown">
        <h2>Sales and refunds</h2>
        <p>Discounts and recorded merchandise refunds apply to the original order date. Figures cover your marketplace items on reconciled paid orders and exclude tax and shipping.</p>
        <table><thead><tr><th scope="col">Measure</th><th scope="col">This period</th><th scope="col">Previous</th></tr></thead><tbody>
            @foreach(['gross_cents' => 'Gross merchandise sales', 'discount_cents' => 'Discounts', 'refund_cents' => 'Merchandise refunds', 'net_cents' => 'Net merchandise sales', 'units' => 'Items sold', 'refunded_units' => 'Items refunded'] as $key => $label)
                <tr><th scope="row">{{ $label }}</th><td>{{ str_ends_with($key, '_cents') ? $money($current[$key]) : number_format($current[$key]) }}</td><td>{{ str_ends_with($key, '_cents') ? $money($previous[$key]) : number_format($previous[$key]) }}</td></tr>
            @endforeach
        </tbody></table>
    </section>
    <section class="panel">
        <h2>Video performance</h2>
        <p>Marketplace videos record lifetime plays and product-tag clicks. A tagged marketplace order links sales to a video. Purchases on external stores are outside this reporting.</p>
        <dl class="stats-list">
            <div><dt>Video plays · lifetime</dt><dd>{{ number_format($report['video_plays']) }}</dd></div>
            <div><dt>Product-tag clicks · lifetime</dt><dd>{{ number_format($report['video_clicks']) }}</dd></div>
            <div><dt>Video-attributed net sales</dt><dd>{{ $money($current['video_sales_cents']) }} <small>Previous {{ $money($previous['video_sales_cents']) }}</small></dd></div>
            <div><dt>Video-attributed orders with retained items</dt><dd>{{ number_format($current['video_orders']) }} <small>Previous {{ number_format($previous['video_orders']) }}</small></dd></div>
        </dl>
    </section>
    <section class="panel">
        <div class="heading-row"><h2>Advertising</h2><a class="button secondary" href="{{ route('marketplace.public.advertising', ['maker' => $maker->id]) }}">Manage advertising</a></div>
        <p>{{ $ads['campaigns'] === 1 ? '1 campaign request' : number_format($ads['campaigns']).' campaign requests' }} through {{ $report['as_of']->format('M j, Y') }}. @if($ads['reported_days'] === 0)Delivery reporting is unavailable for this period.@else Metrics cover the submitted delivery reports for this period.@endif</p>
        <dl class="stats-list stats-ads">
            @foreach(['impressions' => 'Impressions', 'clicks' => 'Ad clicks', 'spend_cents' => 'Ad spend', 'attributed_sales_cents' => 'Ad-attributed sales'] as $key => $label)
                <div><dt>{{ $label }}</dt><dd>{{ $ads[$key] === null ? 'Unavailable' : (str_ends_with($key, '_cents') ? $money($ads[$key]) : number_format($ads[$key])) }}</dd></div>
            @endforeach
            <div><dt>Click-through rate (CTR)</dt><dd>{{ $ads['ctr'] === null ? 'Unavailable' : number_format($ads['ctr'], 2).'%' }}</dd></div>
        </dl>
        <small>Ad clicks divided by reported impressions. Local Ad pilot counts appear separately under Manage advertising.</small>
    </section>
</div>
@endsection
