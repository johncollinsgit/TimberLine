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
.monthly-ads .ad-actions{display:flex;gap:.55rem;flex-wrap:wrap}
.monthly-ads .ad-terms{display:flex;align-items:baseline;gap:.4rem .8rem;flex-wrap:wrap;padding-block:.6rem;border-block:1px solid #e4e5dc}
.monthly-ads .ad-rate{font-weight:700;color:#20392b}
@media(max-width:520px){.monthly-ads .ad-numbers{grid-template-columns:1fr 1fr}.monthly-ads .ad-numbers label:first-child{grid-column:1/-1}.monthly-ads .ad-form>.button{width:100%}}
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
    <strong class="ad-tag">Sandbox · Test card only</strong>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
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
                <p><strong>{{ number_format($planData['goal']) }} {{ $planData['metric'] }}</strong> goal @if($planData['budget_cents'] > $planData['cents'])· {{ $money($planData['budget_cents']) }} spend limit @endif</p>
            </div>
            @if(in_array($plan->status, ['draft','checkout'], true))
                <form method="post" class="ad-form" action="{{ route('marketplace.public.maker.monthly-ads.checkout', $maker->id) }}">
                    @csrf
                    <input type="hidden" name="quote" value="{{ app(\App\Services\Marketplace\MonthlyAdPilot::class)->quoteVersion($plan) }}">
                    <label class="ad-consent"><input type="checkbox" name="renewal" value="yes" required>
                        <span>Renew monthly while this ad can run. Pause or cancel anytime.</span>
                    </label>
                    <div class="ad-actions">
                        <button class="button">{{ $plan->status === 'checkout' ? 'Resume sandbox checkout' : 'Start sandbox checkout' }}</button>
                        @if($plan->status === 'draft')
                            <a class="button secondary" href="{{ route('marketplace.public.maker.monthly-ads', ['id'=>$maker->id,'edit'=>1]) }}">Edit goal</a>
                        @endif
                    </div>
                </form>
            @else
                <p class="ad-tag" role="status">{{ ['active'=>'Running','paused'=>'Paused','payment_required'=>'Payment needs attention','review'=>'Checking payment','refunded'=>'Placement unavailable · Refunded'][$plan->status] ?? 'Check status' }}</p>
                @if($plan->status === 'active' && $period)
                    <p>Next renewal {{ \Carbon\CarbonImmutable::parse($period->payload['through'])->addDay()->format('M j, Y') }}</p>
                @endif
                @if($plan->status !== 'review')
                <form method="post" class="ad-actions" action="{{ route('marketplace.public.maker.monthly-ads.stop', $maker->id) }}">
                    @csrf
                    @if($plan->status === 'active')<button class="button secondary" name="action" value="pause">Pause delivery</button>@endif
                    <button class="button secondary" name="action" value="cancel">End plan</button>
                </form>
                @endif
            @endif
        </section>
    @endif
    @if(!$plan || $editing)
        <section class="ad-panel">
            <h2>{{ $plan ? 'Edit your goal' : 'Plan your first month' }}</h2>
            @if($sources->isNotEmpty() && $price >= 50)
                <form method="post" class="ad-form" action="{{ route('marketplace.public.maker.monthly-ads.preview', $maker->id) }}">
                    @csrf
                    <label>Reviewed product spotlight
                        <select name="creative" required>
                            @foreach($sources as $source)
                                <option value="{{ $source->request_id }}" @selected((int) old('creative', $planData['source'] ?? 0) === $source->request_id)>{{ $source->headline }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="ad-numbers">
                        <label>Goal
                            <select name="metric"><option value="views">Ad views</option><option value="clicks" @selected(old('metric', $planData['metric'] ?? '') === 'clicks')>Product clicks</option></select>
                        </label>
                        <label>Monthly target<input name="goal" type="number" min="1" max="1000000" required value="{{ old('goal', $planData['goal'] ?? '') }}"></label>
                        <label>Monthly spend limit ($)<input name="budget" type="number" min="{{ $price/100 }}" max="1000" step=".01" required value="{{ old('budget', ($planData['budget_cents'] ?? $price)/100) }}"></label>
                    </div>
                    <button class="button">Preview your ad</button>
                </form>
            @else
                <p>{{ $price < 50 ? 'The sandbox price is being set.' : 'Start with a reviewed product spotlight. It will appear here after its original run.' }}</p>
                <a class="button secondary" href="{{ route('marketplace.public.advertising', ['maker'=>$maker->id]) }}">View ad placements</a>
            @endif
        </section>
    @endif
    <section class="ad-panel">
        <h2>Monthly reports</h2>
        @forelse($history as $report)
            <a class="button secondary" href="{{ route('marketplace.public.maker.monthly-ads.report', [$maker->id, $report->uuid]) }}">View report · {{ $report->payload['report']['through'] }}</a>
        @empty
            <p>Your first report arrives at the end of the paid month.</p>
        @endforelse
    </section>
</section>
@endsection
