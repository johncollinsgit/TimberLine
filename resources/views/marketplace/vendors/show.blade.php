@extends('marketplace.layout')
@section('title','Private booth offer')
@include('marketplace.applications.style')
@include('marketplace.vendors.style')
@section('content')
<div class="page-shell mm-call vendor-desk" style="max-width:46rem">
    <p>Private booth details · {{ $vendor->name }}</p>
    <h1>{{ $market->name }}</h1>
    <p>{{ $market->dateLabel() }}<br>{{ $market->address }}</p>
    @if($market->hasCancellationNotice)
        <p class="call-note">The organizer cancelled this date.</p>
    @endif
    @if($vendor->maker_id && $vendor->status === 'confirmed' && $market->status === 'published' && $vendor->maker?->status === 'approved')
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
        @elseif($vendor->balanceCents())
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
