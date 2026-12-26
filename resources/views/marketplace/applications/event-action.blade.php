@if(($basketPreview ?? false) && !$market->hasCancellationNotice && $market->starts_at?->isFuture())
    @php
        $applicant = $planner ?? app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request());
        $actions = app(\App\Services\Marketplace\MarketApplicationLinks::class)->eventActions($market, $applicant);
    @endphp
    @if($actions->isNotEmpty())
        @if($actions->count() > 1)<details class="mb-event-shops"><summary>Maker applications · Choose a shop</summary>@endif
        @foreach($actions as $action)
            <section class="mb-event-apply" aria-label="Maker applications">
                <div>
                    <strong>{{ $action['title'] }}</strong>
                    @if(isset($action['note']))<span>{{ $action['note'] }}</span>@endif
                    @if(filled($action['cost'] ?? null))<span>{{ $action['cost'] }}</span>@endif
                    @if(filled($action['fee'] ?? null))<span>Booth fee · {{ $action['fee'] }}</span>@endif
                    @if(isset($action['deadline']))<span>Apply by {{ $action['deadline']->timezone($market->timezone)->format('M j, g:i a T') }}</span>@endif
                </div>
                @if(isset($action['url']))
                    <a href="{{ $action['url'] }}" @if($action['external'] ?? false) target="_blank" rel="nofollow noopener noreferrer" @endif>{{ $action['label'] }}</a>
                @endif
            </section>
        @endforeach
        @if($actions->count() > 1)</details>@endif
        <style>
            html[data-basket-preview] .mb-event-shops summary{cursor:pointer;padding:14px 16px;background:var(--mb-white);border:1px solid var(--mb-line);border-radius:12px;font:600 .94rem/1.35 var(--mb-sans);color:var(--mb-ink)}
            html[data-basket-preview] .mb-event-apply{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px 18px;margin:1rem 0;padding:14px 16px;border:1px solid var(--mb-line);border-radius:14px;background:var(--mb-white);color:var(--mb-ink);overflow-wrap:anywhere}
            html[data-basket-preview] .mb-event-apply div{display:grid;gap:3px;min-width:0}
            html[data-basket-preview] .mb-event-apply strong{font:normal 1.3rem/1.2 var(--mb-display)}
            html[data-basket-preview] .mb-event-apply span{font:500 .88rem/1.4 var(--mb-sans)}
            html[data-basket-preview] .mb-event-apply a{display:flex;align-items:center;justify-content:center;min-height:44px;max-width:100%;padding:10px 16px;box-sizing:border-box;border-radius:10px;background:var(--mb-olive);color:var(--mb-white);font:700 .94rem/1.35 var(--mb-sans);text-align:center;text-decoration:none}
            html[data-basket-preview] .mb-event-apply a:is(:hover,:focus-visible){background:var(--mb-ink)}
            @media(max-width:520px){html[data-basket-preview] .mb-event-apply a{width:100%}}
        </style>
    @endif
@endif
