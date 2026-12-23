@extends('marketplace.management-layout', ['consoleRole'=>'operator', 'consoleContext'=>'Marketplace operations', 'consoleTitle'=>'Shopping study', 'consoleTab'=>'hq', 'consoleBase'=>route('marketplace.operator.index')])
@section('title', 'Return visits')
@push('head')
<style>
.mm-console .return-report{max-width:1050px;margin:auto;color:#273f32;font-variant-numeric:tabular-nums;line-height:1.4}
.return-report .report-heading{display:flex;gap:6px;align-items:center;justify-content:space-between;flex-wrap:wrap;margin:0 0 14px}
.mm-console .return-report :is(h1,h2,p,dl,dd){margin:0}
.mm-console .return-report h1{font-size:clamp(23px,4vw,32px)}
.mm-console .return-report h2{font-size:21px}
.return-report .report-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,360px),1fr));gap:14px}
.return-report article{border:1px solid #dcdacf;background:#fffefa;border-radius:14px;padding:16px;min-width:0}
.return-report .report-grid dl>div{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:10px;padding:11px 0;border-bottom:1px solid #e7e4d9}
.return-report dt{font-size:15px;overflow-wrap:anywhere}
.return-report dd{display:grid;text-align:right;font-size:16px;font-weight:650}
.return-report :is(small,p){color:#536559;font-size:14px;font-weight:400}
.return-report .report-grid details{padding:0;margin:6px 0 0;border:none;background:transparent}
.return-report summary{display:flex;align-items:center;justify-content:space-between;min-height:44px;cursor:pointer;font-size:14px;font-weight:600}
.return-report summary svg{flex:none}
.return-report details[open] summary svg{transform:rotate(180deg)}
.return-report summary::-webkit-details-marker{display:none}
.return-report .report-grid article{padding-bottom:8px}
</style>
@endpush
@section('content')
@php
    $groups = [
        ['Coming back', [
            ['Returned within 7 days', 'back7', 'day7'],
            ['Returned within 28 days', 'back28', 'day28'],
            ['Repeat order fulfilled within 60 days', 'repeat', 'repeatEligible'],
        ], 'Community, Watch and other public pages count on a later UTC day. Only complete windows count. A second order must be placed and fulfilled within 60 days, including collection for market pickups.'],
        ['Maker replies', [
            ['Video answer within 48 hours', 'answered', 'questions'],
            ['Video question unanswered after 48 hours', $counts['questions'] - $counts['answered'], 'questions'],
            ['Video reply opened', 'opened', 'answered'],
            ['Answered video questions with a like', 'helpful', 'answered'],
            ['Private answer within 48 hours', 'privateAnswered', 'privateQuestions'],
            ['Private question unanswered after 48 hours', $counts['privateQuestions'] - $counts['privateAnswered'], 'privateQuestions'],
            ['Private reply opened', 'privateOpened', 'privateAnswered'],
        ], 'Likes must come from the shopper who asked. Private totals include only opted-in shoppers and replies linked to their question. An open means the shopper loaded that reply.'],
        ['Marketplace orders', [
            ['Verified fulfillment', 'fulfilled', 'retained'],
            ['Ready by market opening', 'onTime', 'timed'],
            ['Market pickups with ready-time evidence', 'timed', 'marketPickups'],
            ['Collected in pickup window', 'collectedOnTime', 'collectionTimed'],
            ['Market pickups with handoff evidence', 'collectionTimed', 'marketPickups'],
            ['Orders with refunds', 'refunded', 'paid'],
            ['Order problems reported', 'issues', 'paid'],
        ], 'Verified fulfillment covers all kept items on cleared orders. Pickup timing uses the original market schedule and excludes shipping. Refunds and private help requests include paid orders under review.'],
        ['Shopify handoffs', [
            ['Confirmed paid receipts', 'shopifyPaid', null],
            ['Receipts with refunds', 'shopifyRefunded', 'shopifyPaid'],
            ['Orders with fulfillment status', 'shopifyWithStatus', 'shopifyRetained'],
            ['Marked fulfilled by Shopify', 'shopifyFulfilled', 'shopifyWithStatus'],
        ], 'These totals use confirmed receipts for checkouts started by study members. Fulfillment is the most recent status Shopify supplied for receipts with paid items remaining.'],
        ['Discovery and alerts', [
            ['New shops in suggestions', 'new', 'slots'],
            ['Video alerts muted', 'muted', 'joined'],
            ['Members blocking someone', 'blocked', 'joined'],
        ], 'The first set of Following suggestions each day counts once per member. Each member with all video alerts off or a muted video counts once. Block totals reflect current settings.'],
    ];
@endphp
<section class="return-report">
    <div class="report-heading">
        <h1>Return visits</h1>
        <a class="button secondary" href="{{ route('marketplace.operator.hq') }}">Back to HQ</a>
        <div style="flex-basis:100%">
            @if($start)
                <p>{{ $counts['joined'] }} joined · {{ $counts['visitors'] }} visited · {{ $counts['buyers'] }} marketplace {{ Str::plural('buyer', $counts['buyers']) }}</p>
                <small>Since {{ $start->format('M j, Y') }} · First 90 days per study member · Separate from the HQ sales period</small>
            @else
                <p>No members have joined the shopping study.</p>
            @endif
        </div>
    </div>
    <div class="report-grid">
        @foreach($groups as [$title, $rows, $description])
            <article>
                <h2>{{ $title }}</h2>
                <dl>
                    @foreach($rows as [$label,$numerator,$denominator])
                        @php
                            $number = is_int($numerator) ? $numerator : $counts[$numerator];
                            $total = $denominator === null ? null : $counts[$denominator];
                        @endphp
                        <div><dt>{{ $label }}</dt><dd>
                            @if($total === null && $counts['joined'])
                                {{ $number }}
                            @elseif($total)
                                {{ round(100 * $number / $total, 1) }}%
                                <small>{{ $number }} of {{ $total }}</small>
                            @else
                                <small>Unknown</small>
                            @endif
                        </dd></div>
                    @endforeach
                </dl>
                <details><summary>How we count<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 9 7 7 7-7"/></svg></summary><p>{{ $description }}</p></details>
            </article>
        @endforeach
    </div>
</section>
@endsection
