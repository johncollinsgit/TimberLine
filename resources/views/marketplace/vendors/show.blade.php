@extends('marketplace.layout')
@section('title','Private booth offer')
@include('marketplace.applications.style')
@include('marketplace.vendors.style')
@push('head')
<style>
.mm-call.vendor-desk.mm-offer{display:grid;gap:8px;padding-block:16px 6rem;overflow-wrap:anywhere}
.mm-call.vendor-desk.mm-offer h1{font-size:clamp(25px,4vw,32px);line-height:1.15;margin:0}
.mm-call.vendor-desk.mm-offer p{font-size:14px;line-height:1.45;margin:0}
.mm-call.vendor-desk.mm-offer .paper{display:grid;gap:10px;min-width:0;padding:14px;border-radius:16px;margin-top:6px}
.mm-call.vendor-desk.mm-offer .call-note{border:0;border-radius:10px;padding:9px 12px;background:#edf3ea}
.mm-call.vendor-desk.mm-offer .button{min-height:44px;width:100%;justify-content:center}
.mm-call.vendor-desk.mm-offer .stack{display:grid;gap:7px;padding:0;margin:0}
.mm-call.vendor-desk.mm-offer .vd-record{font-size:14px;gap:6px}
</style>
@endpush
@section('content')
<div class="page-shell mm-call vendor-desk mm-offer" style="max-width:40rem">
    <p>Private booth details · {{ $vendor->name }}</p>
    <h1>{{ $market->name }}</h1>
    <p>{{ $market->dateLabel() }}<br>{{ $market->address }}</p>
    @if($market->hasCancellationNotice)
        <p class="call-note">The organizer cancelled this date.</p>
    @endif
    @if($vendor->maker_id && $vendor->status === 'confirmed' && $market->status === 'published' && $vendor->maker?->status === 'approved')
        <a class="button secondary compact" href="{{ route('marketplace.public.market.questions', [$market->id, 'vendors']) }}">Vendor Q&amp;A</a>
        <a class="text-link" href="{{ route('marketplace.public.organizer.messages', ['marketId' => $market->id, 'channel' => 'vendors']) }}">Vendor messages</a>
    @endif
    <section class="paper">
        <div class="vd-record">
            <strong>{{ $vendor->booth ? 'Booth '.$vendor->booth : 'Space to be assigned' }}</strong>
            <span class="vd-tag">{{ $vendor->rosterStatus() }}</span>
        </div>
        @if($vendor->fee_cents !== null)
            <p><strong class="vd-amount">{{ '$'.number_format($vendor->balanceCents()/100, 2) }}</strong> due</p>
            <p>Fee {{ '$'.number_format($vendor->fee_cents/100, 2) }} · Paid {{ '$'.number_format($vendor->paid_cents/100, 2) }} · {{ $vendor->paymentStatus() }}</p>
        @else
            <p>The organizer hasn’t listed a fee.</p>
        @endif
        @if($vendor->hold_until)
            <p class="call-note">{{ $vendor->hold_until->isPast() ? 'Hold deadline passed' : 'Held until' }} · {{ $vendor->hold_until->timezone($market->timezone)->format('M j, Y, g:i a T') }}. Your place confirms after full payment.</p>
        @elseif($vendor->due_on)
            <p>Due {{ $vendor->due_on->format('M j, Y') }}</p>
        @endif
        @include('marketplace.series.booth-terms', ['terms' => $vendor->details])
        @if($vendor->boothCreditCents())
            <p class="call-note">Booth credit used · {{ '$'.number_format($vendor->boothCreditCents()/100, 2) }}</p>
        @endif
        @if($vendor->accepted_at && $vendor->needsBoothAgreement() && !$market->hasCancellationNotice)
            <form method="post" action="{{ $vendor->privateUrl() }}" class="stack">
                @csrf
                <input type="hidden" name="revision" value="{{ $vendor->revision }}">
                <label class="check"><input type="checkbox" name="agreement" value="1" required>I accept the fee and cancellation terms.</label>
                <button class="button compact" name="action" value="accept-policy">Accept terms</button>
            </form>
        @endif
        @foreach($credits as $credit)
            @php($available = min($vendor->balanceCents(), $credit->payload['remaining']))
            <form method="post" action="{{ $vendor->privateUrl() }}" class="stack">
                @csrf
                <input type="hidden" name="credit" value="{{ $credit->id }}">
                <input type="hidden" name="revision" value="{{ $vendor->revision }}">
                <input type="hidden" name="amount" value="{{ $available }}">
                <p>Credit with this organizer · {{ '$'.number_format($credit->payload['remaining']/100, 2) }}</p>
                <button class="button compact" name="action" value="credit">Apply {{ '$'.number_format($available/100, 2) }} credit</button>
            </form>
        @endforeach
        @if($paymentUrl)
            <a class="button compact" href="{{ $paymentUrl }}" rel="noopener noreferrer nofollow">Pay with Square</a>
        @elseif($booking['paid'] ?? false)
            <details>
                <summary>Sandbox receipt · {{ \App\Services\Marketplace\MarketCloseout::money($booking['total']) }}</summary>
                <p>Booking fee {{ \App\Services\Marketplace\MarketCloseout::money($booking['fee']) }} included · Square location ending {{ $booking['location'] }}</p>
                <p class="mono">{{ $booking['receipt'] }}</p>
            </details>
        @elseif($booking)
            @php($money = \App\Services\Marketplace\MarketCloseout::money(...))
            <form method="post" class="stack" action="{{ $vendor->privateUrl() }}">@csrf
                <input type="hidden" name="revision" value="{{ $vendor->revision }}">
                <input type="hidden" name="offer" value="{{ $booking['signature'] }}">
                <strong>Square Sandbox · No real money moves</strong>
                <p>{{ $market->name }} · Square location ending {{ $booking['location'] }}<br>
                    Booth {{ $money($vendor->fee_cents) }} · Booking fee {{ $money($booking['fee']) }}</p>
                @if($booking['fee'])
                    <p class="call-note">If event fees exceed {{ $money($booking['cap']) }}, your share of the excess is calculated at closeout.</p>
                @endif
                <label class="check"><input type="checkbox" name="fee_consent" value="1" required> I authorize this test payment of {{ $money($booking['total']) }}, including the booking fee.</label>
                <button class="button compact" name="action" value="sandbox-pay">{{ $booking['retry'] ? 'Check original test payment' : 'Test payment' }} · {{ $money($booking['total']) }}</button>
            </form>
        @elseif($vendor->balanceCents() && !$vendor->needsBoothAgreement() && $credits->isEmpty())
            <p>Arrange payment directly with the organizer if you don’t have an invoice.</p>
        @endif
        @if($vendor->status === 'invited' && $market->starts_at->isFuture())
            @if(! $vendor->accepted_at && $application?->status === 'offered' && filled($application->submission['terms'] ?? null))
                <p class="call-note">{{ $application->submission['terms'] }}</p>
            @endif
            @unless($vendor->accepted_at || $market->hasCancellationNotice)
                @if($vendor->balanceCents() && $vendor->details['confirmation'] === 'payment')
                    <p>Accept to hold this space for up to {{ $vendor->details['hold_hours'] }} hours or until market start. If unpaid, the organizer will {{ ['manual'=>'review the hold','release'=>'release the space','waitlist'=>'move you to the waitlist'][$vendor->details['overdue']] }}.</p>
                @else
                    <p>Your place confirms when you accept.</p>
                @endif
                <form method="post" class="form-grid" action="{{ $vendor->privateUrl() }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $vendor->revision }}">
                    <label class="check"><input type="checkbox" name="agreement" value="1" required> I accept this date, fee and terms. {{ $vendor->maker_id ? 'My shop will appear on the public roster once confirmed.' : 'My invitation stays private.' }}</label>
                    <button class="button compact" name="action" value="accept">Accept booth offer</button>
                </form>
            @endunless
            @unless($vendor->paid_cents)
                <details><summary>Decline this space</summary>
                    <form method="post" action="{{ $vendor->privateUrl() }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $vendor->revision }}">
                        <button class="button compact secondary" name="action" value="decline">Decline and release</button>
                    </form>
                </details>
            @endunless
        @endif
    </section>
    @if(array_diff($vendor->details['forms'], ['off']))
        <section class="paper">
            <h2>Paperwork</h2>
            @foreach($vendor->details['forms'] as $key => $state)
                @continue($state === 'off')
                <div class="vd-record call-line">
                    <strong>{{ \App\Models\Marketplace\VendorAccount::FORMS[$key] }}</strong>
                    <span>{{ \App\Models\Marketplace\VendorAccount::STATES[$state] }}</span>
                    @if($state !== 'received' && isset($links[$key]))
                        <a class="text-link" target="_blank" rel="noopener noreferrer nofollow" href="{{ $links[$key] }}">Open {{ parse_url($links[$key], PHP_URL_HOST) }}</a>
                    @endif
                </div>
            @endforeach
            <p class="vd-help">The organizer updates your checklist after reviewing your paperwork. Contact them directly if a form is missing.</p>
        </section>
    @endif
</div>
@endsection
