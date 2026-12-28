@extends('marketplace.management-layout', ['consoleRole'=>'operator','consoleContext'=>'Everbranch','consoleTitle'=>'Markets & Makers HQ','consoleTab'=>'hq','consoleBase'=>route('marketplace.operator.index')])
@section('title','Markets & Makers HQ')
@push('head')
<style>
.mm-console .hq{--ink:#153d32;--paper:#fffdf7;--hair:#d3ddcf;color:var(--ink);max-width:1440px;margin:auto;overflow-wrap:anywhere}
.hq :is(h1,h2,p){margin:0}.hq h2{font:normal clamp(22px,2vw,30px)/1.16 Georgia,serif;color:var(--ink)}
.hq .heading-row,.hq .facts,.hq .period{display:flex;gap:12px;align-items:center;flex-wrap:wrap;justify-content:space-between}
.hq .period a{padding:8px 12px;border-bottom:2px solid var(--hair);color:var(--ink);font-weight:600;text-decoration:none}
.hq .period [aria-current]{border-color:#b35425;background:#fff7e9}
.hq .panes,.hq .split{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px;margin:18px 0}
.hq .split{grid-template-columns:minmax(0,1.3fr) minmax(0,1fr)}.hq .box{border:1px solid var(--hair);background:var(--paper);padding:clamp(16px,2.3vw,32px);min-width:0;border-radius:14px}
.hq .earn{background:var(--ink);color:#fff7d9}.hq .earn :is(p,a,small,summary,h2){color:inherit}
.hq .total{font:normal clamp(42px,5.4vw,79px)/1.3 Georgia,serif;display:block;font-variant-numeric:tabular-nums}
.hq .row{display:flex;justify-content:space-between;gap:16px;align-items:baseline;padding:10px 0;border-bottom:1px solid #a5ac9c61;color:inherit;text-decoration:none}
.hq .row b{white-space:nowrap;font-variant-numeric:tabular-nums}.hq .todo b{color:#9a421c}
.hq a.row:hover,.hq a.row:focus-visible{text-decoration:underline}.hq .muted{opacity:.8;font-size:.87rem;margin:10px 0}
.hq .facts{justify-content:flex-start;gap:12px 30px;margin:20px 0}.hq .facts b{display:block;font:normal 32px Georgia,serif}
.hq details{padding-top:12px}.hq summary{cursor:pointer;font-weight:bold}.hq .rank{margin:15px 0 4px}.hq .rank meter{width:100%;height:12px}
.hq .clips{display:grid;align-items:center;grid-template-columns:minmax(0,2fr) repeat(3,minmax(74px,1fr));gap:10px;padding:14px 0;border-bottom:1px solid var(--hair)}
.hq .clips small{display:block;font-size:13px}.hq a{color:inherit}.hq .clips b{font-size:18px}
@media(max-width:970px){.hq .panes,.hq .split{grid-template-columns:1fr}.hq .clips{grid-template-columns:repeat(3,minmax(0,1fr))}.hq .clips a{grid-column:1/-1}.hq .period{gap:4px}}
.mm-console .hq .hq-shortcuts{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:18px}
.mm-console .hq .hq-shortcuts a{display:grid;place-items:center;min-height:44px;padding:6px 14px;border:1px solid #c8d2c5;border-radius:10px;color:#243b2d;background:#fffefa;text-decoration:none;font-size:14px;font-weight:600;text-align:center}
.mm-console .hq .hq-shortcuts a:hover{background:#edf3e9}
.mm-console .hq .heading-row{gap:4px;margin-bottom:10px}
.mm-console .hq .heading-row h1{margin:0;font-size:clamp(22px,3vw,28px)}
.mm-console .hq .period{display:grid;grid-template-columns:repeat(4,1fr);gap:0;max-width:420px;background:#eeeee7;border-radius:12px;padding:3px}
.mm-console .hq .period a{display:grid;place-items:center;min-height:44px;padding:4px 1px;font-size:14px;border:0;border-radius:10px}
.mm-console .hq .period a[aria-current]{background:#213d2c;color:white}
@media(max-width:600px){.mm-console .hq .hq-shortcuts a{flex:1 1 calc(50% - 5px);padding-inline:5px}}
</style>
@endpush
@section('content')
@php($usd = static fn($v) => ($v<0?'−':'').'$'.number_format(abs($v)/100,2))
<div class="hq">
    <nav class="hq-shortcuts" aria-label="HQ tools">
        @if(app(\App\Services\Marketplace\NightWatchAccess::class)->allows(auth()->user()))
            <a href="{{ route('marketplace.operator.hq.watch') }}">Night Watch</a>
        @endif
        <a href="{{ route('marketplace.operator.pilot-checks') }}">Pilot checklist</a>
        @if(app(\App\Services\Marketplace\ReturnStudy::class)->invited())
            <a href="{{ route('marketplace.operator.hq.returns') }}">Return visits</a>
        @endif
        @if(app(\App\Services\Marketplace\MarketplaceAccess::class)->canConfirmOrganizer(auth()->user()))
            <a href="{{ route('marketplace.operator.pilot') }}">Rates &amp; settings</a>
            <a href="{{ route('marketplace.operator.series') }}">Series &amp; coordinators</a>
            @if(Route::has('marketplace.operator.wholesale'))<a href="{{ route('marketplace.operator.wholesale') }}">Wholesale</a>@endif
        @endif
    </nav>
    <div class="heading-row">
        <h1>Sales overview</h1>
        <small>{{ $from->format('M j, Y') }} – {{ $to->format('M j, Y') }} · Eastern</small>
    </div>
    <nav class="period" aria-label="Reporting period">@foreach([7,30,90,365] as $n)<a href="?days={{ $n }}" @if($days === $n) aria-current="page" @endif>{{ $n }} days</a>@endforeach</nav>
    @include('marketplace.partials.hq-performance')
    <div class="split">
        <section class="box earn">
            <h2>What the marketplace kept</h2>
            <strong class="total">{{ $usd($earnings['contribution']) }}</strong>
            <p>Estimated contribution from direct orders after known costs, before overhead.</p>
            <div class="facts"><span><b>{{ $usd($earnings['sales']) }}</b>Net merchandise</span><span><b>{{ $earnings['orders'] }}</b>Live orders</span><span><b>{{ $earnings['refunds'] }}</b>Units refunded</span></div>
            @if($earnings['unknown'] || $earnings['held'])<p><a href="{{ route('marketplace.operator.index',['tab'=>'orders','from'=>$from->toDateString(),'to'=>$to->toDateString()]) }}">{{ $earnings['unknown'] }} missing processing costs · {{ $earnings['held'] }} orders excluded for review</a></p>@endif
            <details open><summary>How this adds up</summary>
                @foreach(['supplier'=>'Maker share','gross'=>'Retained before costs','processor'=>'Known payment costs','organizer'=>'Organizer share','shipping'=>'Shipping subsidies and refund costs'] as $key=>$label)
                    <div class="row"><span>{{ $label }}</span><b>{{ $key==='processor' && $earnings['orders']>0 && $earnings['orders']===$earnings['unknown'] ? 'Unavailable' : $usd($earnings[$key]) }}</b></div>
                @endforeach
                <p class="muted">Net merchandise excludes tax and shipping and reflects discounts and refunded units. Figures use order date and exclude tests. Subscription and advertising income are outside this total.</p>
            </details>
            <a class="row" href="{{ route('marketplace.operator.channel-commissions') }}"><span>Shopify commission receivable</span><b>{{ $usd($earnings['hosted']) }}</b></a>
            <p class="muted">On {{ $usd($earnings['hostedSales']) }} in eligible Shopify sales. Matched to receipts from this period.</p>
            @foreach(['submitted'=>'Usage submitted, net','billed'=>'Invoiced','collected'=>'Partner payments matched','due'=>'Outstanding','reversed'=>'Usage reversed','over'=>'Credits to reconcile'] as $key=>$label)
                <div class="row"><span>{{ $label }}</span><b>{{ $usd($earnings['billing'][$key]) }}</b></div>
            @endforeach
        </section>
        <section class="box"><h2>Needs your attention</h2><p class="muted">Open items across all dates</p>
            @if(($messageReports ?? collect())->isNotEmpty())
                <details><summary>Reported event messages ({{ $messageReports->count() }})</summary>
                @foreach($messageReports as $report)
                    <form method="post" action="{{ route('marketplace.operator.market-messages.review',$report->id) }}">@csrf
                        <strong>Event #{{ $report->subject_id }} · {{ $report->payload['name'] }}</strong>
                        <p style="overflow-wrap:anywhere">{{ $report->payload['body'] }}</p>
                        @if($report->payload['attachment'])<p>Includes a private attachment</p>@endif
                        <button class="button compact secondary" name="decision" value="keep">Keep</button>
                        <button class="button compact" name="decision" value="hide">Hide message</button>
                    </form>
                @endforeach
                </details>
            @endif
            @foreach($attention as [$label,$count,$url])<a href="{{ $url }}" @class(['row','todo'=>$count>0])><span>{{ $label }}</span><b>{{ $count }}</b></a>@endforeach
            <p class="muted"><a href="{{ route('marketplace.operator.launch') }}">Checkout readiness</a> · <a href="{{ route('marketplace.operator.sellers') }}">Seller readiness</a> · <a href="{{ route('marketplace.operator.support') }}">Support inbox</a> · <a href="{{ route('marketplace.operator.videos') }}">Video review</a></p>
        </section>
    </div>
    <section class="box">
        <h2>After operating costs</h2>
        @if($earnings['development'] || $earnings['overhead'])
        <div class="row"><span>Allocated Codex costs</span><b>{{ $usd($earnings['development']) }}</b></div>
        <div class="row"><span>Other overhead</span><b>{{ $usd($earnings['overhead']) }}</b></div>
        <div class="row"><span>Estimated balance</span><b>{{ $usd($earnings['after_costs']) }}</b></div>
        <p>Direct contribution plus matched Shopify payments, less current monthly costs prorated over 30 days. Excludes other programs and unverified amounts.</p>
        @else
        <p>Set the monthly Codex allocation and overhead in program settings for a cost estimate.</p>
        @endif
    </section>
    @if($earnings['orders'])
    @php($ceiling=max(1,max(array_column($earnings['trend'],'net'))))
    <section class="box" style="margin-bottom:18px">
        <div class="heading-row"><h2>Direct sales over time</h2><span>Net merchandise · {{ $earnings['bucket'] === 1 ? 'Daily' : $earnings['bucket'].'-day periods' }}</span></div>
        <div style="height:104px;display:flex;align-items:end;gap:4px;margin-top:14px" aria-hidden="true">
        @foreach($earnings['trend'] as $period)
            <div style="flex:1;background:{{ $period['net']>0 ? '#356d54' : '#dce5da' }};height:{{ max(3,round($period['net']*100/$ceiling)) }}%;border-radius:3px 3px 0 0" title="{{ $period['start'] }} · {{ $usd($period['net']) }}"></div>
        @endforeach
        </div>
        <div class="heading-row"><small>{{ $from->format('M j') }}</small><small>{{ $to->format('M j') }}</small></div>
        <details><summary>Sales and contribution by period</summary>
        @foreach($earnings['trend'] as $period)
            @if($period['orders'])<div class="row"><span>{{ $period['start'] }} · {{ $period['orders'] }} orders</span><span>{{ $usd($period['net']) }} sales · {{ $usd($period['kept']) }} kept</span></div>@endif
        @endforeach
        </details>
    </section>
    @endif
    @include('marketplace.partials.program-hq')
    @include('marketplace.partials.local-campaigns')
    <section class="box">
        <div class="heading-row"><h2>From a scan to a storefront</h2><a href="{{ route('marketplace.public.invite') }}">Maker QR</a><a href="{{ route('marketplace.public.invite.organizer') }}">Organizer QR</a></div>
        <div class="facts">@foreach($funnel as $key=>$n)<span><b>{{ $n }}</b>{{ $key }}</span>@endforeach</div>
        <div class="facts">@foreach($organizerFunnel as $key=>$n)<span><b>{{ $n }}</b>{{ $key }}</span>@endforeach</div>
        <p class="muted">Tagged invitation visits only. Sign-ins must finish in the same session within 24 hours. An organizer sign-in does not confirm an approved market. One owner may open multiple shops.</p>
        @foreach($sources as $source)<div class="row"><span>{{ $source->name ?? 'General invitation' }}</span><b>{{ $source->conversions }} of {{ $source->visits }} signed in</b></div>@endforeach
    </section>
    <div class="panes">
        <section class="box"><h2>What people bought</h2><p class="muted">Direct sales · ranked by merchandise after refunds</p>
            @forelse($earnings['products'] as $item)
            <div class="rank"><div class="row"><a href="{{ route('marketplace.operator.index',['tab'=>'orders','maker'=>$item['maker'],'from'=>$from->toDateString(),'to'=>$to->toDateString()]) }}">{{ $item['title'] }} · {{ $names[$item['maker']] ?? 'Archived shop' }}</a><b>{{ $item['units'] }} sold · {{ $usd($item['net']) }}</b></div>
            <meter aria-label="Sales relative to top product" value="{{ max(0,$item['net']) }}" min="0" max="{{ max(1,$earnings['products']->first()['net']) }}"></meter></div>
            @empty<p>No qualifying purchases in this period.</p>@endforelse
            <h2 style="margin-top:20px">Products people saved</h2>
            @forelse($saved as $item)<div class="row"><span>{{ $item->title }} · {{ $item->name }}</span><b>{{ $item->saves }} saves</b></div>
            @empty<p class="muted">No direct listings saved during this period.</p>@endforelse
        </section>
        <section class="box"><h2>What people are talking about</h2><p class="muted">New public posts ranked by likes</p>
            @forelse($posts as $post)<a class="row" href="{{ route('marketplace.public.community.show',$post->id) }}"><span><strong>{{ $post->public_name }}</strong><br>{{ Str::limit($post->body,110) }}</span><b>{{ $post->hearts }} likes</b></a>
            @empty<p>No likes on new posts yet.</p>@endforelse
            <h2 style="margin-top:20px">Dates people saved</h2>
            @forelse($events as $event)<a class="row" href="{{ route('marketplace.public.markets.show',$event->slug) }}"><span>{{ $event->name }}</span><b>{{ $event->saves }} saved</b></a>@empty<p class="muted">No upcoming dates saved yet.</p>@endforelse
        </section>
        <section class="box"><h2>Most followed makers</h2><p class="muted">Current audience across all dates</p>
            @forelse($makers as $maker)<a class="row" href="{{ route('marketplace.operator.maker.detail',$maker->id) }}"><span>{{ $maker->name }}</span><b>{{ $maker->fans }} following</b></a>
            @empty<p>No maker follows yet.</p>@endforelse
        </section>
        <section class="box" id="promises"><h2>Community promise</h2>
            <p class="muted">Approved businesses awaiting acknowledgement. Review any reports before taking action.</p>
            @forelse($unsigned as $shop)<a class="row" href="{{ route('marketplace.operator.maker.detail',$shop->id) }}">{{ $shop->name }} <span>Review</span></a>
            @empty<p>All approved shops have acknowledged the promise.</p>@endforelse
        </section>
    </div>
    <section class="box"><h2>Which videos lead to shopping?</h2>
        <p class="muted">Lifetime plays and product clicks alongside merchandise attributed during the selected period.</p>
        @forelse($clips as $clip)
        <div class="clips"><a href="{{ route('marketplace.operator.videos.show',$clip->id) }}">{{ $clip->title }}<small>{{ $clip->maker?->name }}</small></a>
        <span><b>{{ number_format($clip->views) }}</b><small>Plays</small></span>
        <span><b>{{ $clip->tags->sum('clicks') }}</b><small>Product clicks</small></span>
        <span><b>{{ $usd($clip->tags->sum(fn($tag)=>$earnings['clips'][$tag->id] ?? 0)) }}</b><small>Tagged sales</small></span></div>
        @empty<p>Approved videos will appear here.</p>@endforelse
        {{ $clips->links() }}
    </section>
</div>
@endsection
