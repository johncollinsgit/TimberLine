@php($localReport = app(\App\Services\Marketplace\MarketMondays::class)->summary())
<section class="panel">
    <h2>Market Mondays</h2>
    <p>Weekly delivery {{ $localReport['enabled'] ? 'enabled' : 'off' }} · {{ $localReport['campaigns']->get('editorial',0) }} active editorial picks · {{ $localReport['campaigns']->get('sponsored',0) }} sponsorships · {{ $localReport['campaigns']->get('perk',0) }} funded perks</p>
    <p><strong>This week’s email</strong> · {{ $localReport['activity']->get('delivered', 0) }} delivered · {{ $localReport['activity']->get('accepted', 0) }} accepted by provider · {{ $localReport['activity']->get('failed', 0) }} failed · {{ $localReport['activity']->get('unknown', 0) + $localReport['activity']->get('pending', 0) }} awaiting confirmation</p>
    <p><strong>All-time perks</strong> · {{ $localReport['claims'] }} claimed · {{ $localReport['redeemed'] }} redeemed</p>
    @php($adEvidence = $localReport['evidence'])
    <p><strong>Verified sponsorship reports</strong> · {{ $adEvidence->reports }} daily reports · Impressions {{ $adEvidence->impressions ?? 'unavailable' }} · Clicks {{ $adEvidence->clicks ?? 'unavailable' }} · Reported spend {{ $adEvidence->spend_cents === null ? 'unavailable' : '$'.number_format($adEvidence->spend_cents / 100, 2) }}</p>
    <div class="inline-actions">
        @unless(request()->routeIs('marketplace.operator.campaigns'))
            <a class="text-link" href="{{ route('marketplace.operator.campaigns') }}">Manage local placements</a>
        @endunless
        <a class="text-link" href="{{ route('marketplace.public.mondays') }}">Open roundup</a>
        <a class="text-link" href="{{ route('marketplace.operator.advertising') }}">Advertising inquiries and reports</a>
    </div>
</section>
