@extends('marketplace.layout')
@section('title', 'Monthly advertising')
@push('head')
<style>
.monthly-ads{max-width:910px;margin:auto;padding:clamp(.9rem,2.5vw,1.5rem);display:grid;gap:.8rem;color:#273c30}
.monthly-ads :is(h1,h2,p){margin:0}
.monthly-ads h1{font-size:clamp(1.8rem,4vw,2.6rem)}
.monthly-ads .ad-top{display:flex;gap:.55rem;flex-wrap:wrap;align-items:center;justify-content:space-between}
.monthly-ads .ad-top p{font-size:.9rem}
.monthly-ads .ad-top a,.monthly-ads .button{min-height:44px;padding:.55rem .85rem;border-radius:.7rem;display:inline-flex;align-items:center;justify-content:center;text-decoration:none}
.monthly-ads .ad-top a{background:#eef1e7;color:#284535;font-weight:700}
.monthly-ads .ad-panel{background:#fffefa;border:1px solid #d8ddce;border-radius:1rem;padding:clamp(.9rem,2vw,1.2rem);display:grid;gap:.8rem}
.monthly-ads .ad-preview{display:grid;gap:1rem;align-items:center}
.monthly-ads .ad-preview:has(img){grid-template-columns:clamp(82px,24vw,125px) minmax(0,1fr)}
.monthly-ads .ad-preview img{width:100%;height:auto;aspect-ratio:1;object-fit:cover;border-radius:.65rem}
.monthly-ads .ad-preview h2{font-size:clamp(1.25rem,3vw,1.65rem);line-height:1.15;margin-block:.2rem}
.monthly-ads .ad-preview p{overflow-wrap:anywhere}
.monthly-ads .ad-preview small,.monthly-ads .ad-tag{color:#3c5945;background:#edf0e5;border-radius:.4rem;padding:.2rem .45rem;width:fit-content}
.monthly-ads .ad-form{display:grid;gap:.8rem}
.monthly-ads label{display:grid;gap:.35rem;min-width:0;font-weight:650}
.monthly-ads .ad-form label.ad-consent{display:grid;grid-template-columns:1.25rem minmax(0,1fr);gap:.65rem;align-items:center;min-height:44px;margin:0;padding:.55rem .7rem;border:1px solid #d3dacf;border-radius:.7rem;background:#fffefa;font-weight:500;text-align:start;cursor:pointer}
.monthly-ads label.ad-consent input[type=checkbox]{width:1.2rem;height:1.2rem;min-height:0;margin:0;accent-color:#21533d}
.monthly-ads label.ad-consent:has(input:checked){border-color:#568369;background:#edf4ea}
.monthly-ads label.ad-consent:has(input:focus-visible){outline:2px solid #315e49;outline-offset:2px}
.monthly-ads .ad-form :is(input:not([type=checkbox]),select){min-height:44px;width:100%;min-width:0;font-size:1rem}
.monthly-ads .ad-form select{overflow:hidden;text-overflow:ellipsis;border-radius:.65rem;background-color:#fffefa}
.monthly-ads .ad-form input[type=number]{appearance:textfield}
.monthly-ads .ad-form input::-webkit-inner-spin-button{appearance:none;margin:0}
.monthly-ads .ad-numbers{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.55rem}
.monthly-ads .ad-actions{display:flex;align-items:flex-start;gap:.55rem;flex-wrap:wrap}
.monthly-ads .ad-actions :is(form,details){margin:0}
.monthly-ads .ad-actions details{padding:0;border:0;min-width:0}
.monthly-ads .ad-actions details[open]{flex-basis:100%}
.monthly-ads .ad-terms{display:flex;align-items:baseline;gap:.4rem .8rem;flex-wrap:wrap;padding-block:.6rem;border-block:1px solid #e4e5dc}
.monthly-ads .ad-rate{font-weight:700;color:#20392b}
.monthly-ads .ad-help{color:#486154;font-size:.88rem}
.monthly-ads .ad-action-note{background:#f3f5ed;border-radius:.7rem;padding:.7rem .8rem}
.monthly-ads details summary{list-style:none;cursor:pointer;width:fit-content}
.monthly-ads details summary::-webkit-details-marker{display:none}
.monthly-ads details[open] summary{margin-bottom:.6rem}
.monthly-ads .ad-results{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.6rem;margin:0}
.monthly-ads .ad-results>div{padding:.8rem;background:#f0f3ea;border-radius:.65rem;min-width:0}
.monthly-ads .ad-results dt{color:#3e5c4b;font-size:.84rem}
.monthly-ads .ad-results dd{font-size:clamp(1.06rem,3.5vw,1.45rem);margin:0;font-weight:650;font-variant-numeric:tabular-nums}
.monthly-ads .ad-goal{display:grid;gap:.32rem}
.monthly-ads progress{accent-color:#315e49;width:100%;height:.52rem;display:block}
.monthly-ads .ad-report-row{justify-content:space-between;text-align:left;gap:.5rem}
@media(max-width:520px){
    .monthly-ads .ad-numbers{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
    .monthly-ads .ad-numbers label:first-child,.monthly-ads .ad-form>.button{grid-column:1/-1;width:100%}
    .monthly-ads .ad-results{gap:.35rem}
    .monthly-ads .ad-results>div{padding:.55rem .45rem}
    .monthly-ads .ad-actions>*{flex:1 1 8.25rem}
    .monthly-ads .ad-actions summary.button{width:100%}
    .monthly-ads .ad-manage{display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}
    .monthly-ads .ad-manage:has(details[open])>*,
    .monthly-ads .ad-manage>:only-child{grid-column:1/-1}
}
</style>
@endpush
@section('content')
@php
    $ads = \App\Services\Marketplace\MarketplaceAdvertising::LOCAL_DESTINATIONS;
    $planData = $plan?->payload ?? [];
    $money = static fn ($cents) => '$'.number_format($cents/100, 2);
    $shot = $planData['photo'] ?? null;
@endphp
<section class="monthly-ads">
    <header class="ad-top">
        <div><p>{{ $maker->name }}</p><h1>Monthly ads</h1></div>
        <a href="{{ route('marketplace.public.advertising', ['maker'=>$maker->id]) }}">Advertising</a>
    </header>
    @if($sandbox)<strong class="ad-tag">Sandbox · Test card only</strong>@endif
    @if($plan && !$editing)
        <section class="ad-panel">
            <div class="ad-preview">
                @if($shot)<img src="{{ $shot }}" alt="" width="140" height="140">@endif
                <div>
                    <small>Local Ad · {{ $ads[$planData['placement']] }}</small>
                    <h2>{{ $planData['headline'] }}</h2>
                    <p>{{ $planData['copy'] }}</p>
                </div>
            </div>
            <div class="ad-terms">
                <p class="ad-rate">{{ $money($planData['cents']) }} per month</p>
                <p>@if($paidPeriod) Next month · @endif{{ $money($planData['budget_cents']) }} budget · Goal {{ number_format($planData['goal']) }} {{ $planData['metric'] }}</p>
            </div>
            @if(in_array($plan->status, ['draft','checkout'], true))
                @if($enrolling)
                <form method="post" class="ad-form" action="{{ route('marketplace.public.maker.monthly-ads.checkout', $maker->id) }}">
                    @csrf
                    <input type="hidden" name="quote" value="{{ app(\App\Services\Marketplace\MonthlyAdPilot::class)->quoteVersion($plan) }}">
                    <label class="ad-consent"><input type="checkbox" name="renewal" value="yes" required>
                        <span>Charge {{ $money($planData['cents']) }} today and each month this ad can run.
                            <small class="ad-help">Stripe saves your payment method for renewal. Pause or cancel here to stop future charges.</small>
                        </span>
                    </label>
                    <div class="ad-actions">
                        <button class="button">{{ $plan->status === 'checkout' ? 'Resume checkout' : 'Continue to Stripe' }}</button>
                        @if($plan->status === 'draft')
                            <a class="button secondary" href="{{ route('marketplace.public.maker.monthly-ads', ['id'=>$maker->id,'edit'=>1]) }}">Edit plan</a>
                        @endif
                    </div>
                </form>
                @else
                    <p>New paid months are paused.</p>
                @endif
            @else
                <p class="ad-tag" role="status">{{ ['active'=>'Running','paused'=>'Paused','payment_required'=>'Payment needs attention','review'=>'Checking payment','refunded'=>'Placement unavailable · Refunded'][$plan->status] ?? 'Check status' }}</p>
                @if($plan->status === 'active' && $paidPeriod)
                    <p>Next renewal {{ \Carbon\CarbonImmutable::parse($paidPeriod->payload['through'])->addDay()->format('M j, Y') }}</p>
                @elseif($plan->status === 'payment_required')
                    <p>To use a different card, cancel this plan and start a new one. Your reports stay here.</p>
                @endif
            @endif
            @if(in_array($plan->status, ['active','paused','checkout','payment_required','refunded'], true))
                <div class="ad-actions ad-manage">
                    @if($plan->status === 'active' || ($plan->status === 'paused' && $enrolling && $paidPeriod?->payload['through'] >= \App\Services\Marketplace\MonthlyAdPilot::today()))
                        <form method="post" class="ad-form" action="{{ route('marketplace.public.maker.monthly-ads.stop', $maker->id) }}">
                            @csrf
                            <input type="hidden" name="campaign" value="{{ $plan->uuid }}">
                            @if($plan->status === 'active')
                                <button class="button secondary" name="action" value="pause">Pause ad</button>
                            @else
                                <p class="ad-help">Use the rest of this paid month. The next eligible renewal is {{ $money($planData['cents']) }}.</p>
                                <button class="button" name="action" value="resume">Resume ad and renewal</button>
                            @endif
                        </form>
                    @endif
                    <details>
                        <summary class="button secondary">{{ $plan->status === 'checkout' ? 'Close checkout' : 'Cancel plan' }}</summary>
                        <form class="ad-form ad-action-note" method="post" action="{{ route('marketplace.public.maker.monthly-ads.stop', $maker->id) }}">
                            @csrf
                            <input type="hidden" name="campaign" value="{{ $plan->uuid }}">
                            <p class="ad-help">{{ $plan->status === 'checkout' ? 'Close this Stripe payment page and discard the plan.' : 'Stop the ad and future charges. Your reports stay here. Canceling does not refund a delivered month.' }}</p>
                            <button class="button secondary" name="action" value="cancel">{{ $plan->status === 'checkout' ? 'Confirm close checkout' : 'Confirm cancellation' }}</button>
                        </form>
                    </details>
                </div>
            @endif
            @if(in_array($plan->status, ['active','paused'], true))
                <details>
                    <summary class="button secondary">Edit next month’s budget or goal</summary>
                    <form method="post" class="ad-form ad-action-note" action="{{ route('marketplace.public.maker.monthly-ads.goal', $maker->id) }}">
                        @csrf
                        <input type="hidden" name="campaign" value="{{ $plan->uuid }}">
                        @include('marketplace.advertising.monthly-goal-fields', ['minimum' => $planData['cents']])
                        <button class="button">Save for next month</button>
                    </form>
                </details>
            @endif
        </section>
    @endif
    @if(!$plan || $editing)
        <section class="ad-panel">
            <h2>{{ $plan ? 'Edit your goal' : 'Plan your first month' }}</h2>
            @if($sources->isNotEmpty() && $enrolling)
                <form method="post" class="ad-form" action="{{ route('marketplace.public.maker.monthly-ads.preview', $maker->id) }}">
                    @csrf
                    <p><strong>{{ $money($price) }} per month</strong> for one featured product.</p>
                    <label>Product to feature
                        <select name="creative" required>
                            @foreach($sources as $source)
                                <option value="{{ $source->request_id }}" @selected((int) old('creative', $planData['source'] ?? 0) === $source->request_id)>{{ $source->headline }}</option>
                            @endforeach
                        </select>
                    </label>
                    @include('marketplace.advertising.monthly-goal-fields', ['minimum' => $price])
                    <button class="button">Preview your ad</button>
                </form>
            @else
                <p>{{ !$enrolling ? 'New paid months are paused.' : 'Choose a product spotlight after its original run ends.' }}</p>
                <a class="button secondary" href="{{ route('marketplace.public.advertising', ['maker'=>$maker->id]) }}">View ad placements</a>
            @endif
        </section>
    @endif
    @if($current)
        <section class="ad-panel">
            <h2>{{ $plan?->status === 'active' ? 'Results this month' : 'Latest ad results' }}</h2>
            <p class="ad-help">{{ $current['product'] }} · {{ \Carbon\CarbonImmutable::parse($current['starts'])->format('M j') }}–{{ \Carbon\CarbonImmutable::parse($current['through'])->format('M j, Y') }}</p>
            <div class="ad-goal">
                <strong>{{ number_format($current['actual'] ?? 0) }} / {{ number_format($current['target']) }} {{ $current['metric'] }}</strong>
                <progress aria-label="Monthly goal progress" value="{{ min($current['actual'] ?? 0, $current['target']) }}" max="{{ $current['target'] }}"></progress>
            </div>
            <dl class="ad-results">
                <div><dt>Ad views</dt><dd>{{ number_format($current['views'] ?? 0) }}</dd></div>
                <div><dt>Product clicks</dt><dd>{{ number_format($current['clicks'] ?? 0) }}</dd></div>
                <div><dt>Click rate</dt><dd>{{ $current['ctr'] === null ? '—' : $current['ctr'].'%' }}</dd></div>
            </dl>
        </section>
    @endif
    <section class="ad-panel">
        <div class="ad-top">
            <h2>Monthly reports</h2>
            @if($paidPeriod && $resultsPlan)
                @php($emailOn = $resultsPlan->result['report_email'] ?? true)
                <form method="post" action="{{ route('marketplace.public.maker.monthly-ads.report-email', $maker->id) }}">
                    @csrf
                    <input type="hidden" name="campaign" value="{{ $resultsPlan->uuid }}">
                    <button class="button secondary" name="report_email" value="{{ $emailOn ? 'off' : 'on' }}">{{ $emailOn ? 'Turn off report emails' : 'Turn on report emails' }}</button>
                </form>
            @endif
        </div>
        @forelse($history as $report)
            <a class="button secondary ad-report-row" href="{{ route('marketplace.public.maker.monthly-ads.report', [$maker->id, $report->uuid]) }}">
                {{ \Carbon\CarbonImmutable::parse($report->payload['report']['through'])->format('M j, Y') }} <span>View report</span>
            </a>
        @empty
            <p>Your first report is ready at the end of the paid month.</p>
        @endforelse
    </section>
</section>
@endsection
