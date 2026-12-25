@php
    $log = $pickup?->private_details ?? [];
    $reviewMember = isset($log['dispute']) ? app(\App\Services\Marketplace\MarketplaceAccess::class)->identity(request())?->id : null;
    $dispute = $log['dispute'] ?? null;
    $makerSide = $role === 'maker';
    $canWork = $makerSide && $pickup && \App\Services\Marketplace\EventPickupReview::canWork($pickup);
    $canReview = $pickup && \App\Services\Marketplace\EventPickupReview::canReview($pickup);
@endphp
@if((!$makerSide || !request()->attributes->has('studio_maker')) && ($canWork || $canReview || $dispute || isset($log['work_started_at'])))
    @once
        @push('head')
        <style>
            .page-shell .pickup-progress{display:grid;grid-template-columns:minmax(0,1fr);justify-items:stretch;gap:6px;margin:10px 0;text-align:left;overflow-wrap:anywhere}
            .page-shell .pickup-progress :is(form,details){display:grid;min-width:0;gap:7px;margin:0;padding:0}
            .page-shell .pickup-progress details:not([open]){display:block}
            .page-shell .pickup-progress summary{display:flex;align-items:center;min-height:44px;font-weight:600;cursor:pointer}
            .page-shell .pickup-progress p{margin:2px 0 6px}
            .page-shell .pickup-progress :is(button,textarea){box-sizing:border-box;width:100%;min-height:44px;border-radius:10px}
            .page-shell .pickup-progress textarea{font-size:16px}
            .page-shell .pickup-progress small{display:block;color:#536257;line-height:1.4}
        </style>
        @endpush
    @endonce
    <section class="pickup-progress" aria-label="Pickup progress">
        @include('marketplace.pickup.work-history')
        @if($canWork)
            <form method="post" action="{{ route('marketplace.public.pickup.work', [$pickup->line->maker_id, $pickup->order_line_id]) }}">
                @csrf
                <button class="button compact secondary" name="action" value="{{ isset($log['work_started_at']) ? 'complete' : 'start' }}">{{ isset($log['work_started_at']) ? 'Mark work complete' : 'Start work' }}</button>
                <small>We’ll notify the shopper.</small>
            </form>
        @endif
        @if($canReview)
            <details>
                <summary>{{ $dispute ? 'Add a private note' : 'Ask for marketplace review' }}</summary>
                <form method="post" class="stack" action="{{ $makerSide
                    ? route('marketplace.public.pickup.review.maker', [$pickup->line->maker_id, $pickup->order_line_id])
                    : route('marketplace.public.pickup.review.shopper', $pickup->order_line_id) }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $dispute['revision'] ?? 0 }}">
                    <label>What happened?<textarea name="message" rows="3" required maxlength="1500"></textarea></label>
                    <small>Only you and the marketplace team can read your note.</small>
                    <button class="button compact">Send for review</button>
                </form>
            </details>
        @endif
    </section>
@endif
