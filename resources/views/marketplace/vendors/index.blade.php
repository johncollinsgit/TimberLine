@extends('marketplace.layout')
@section('title', 'Vendor desk · '.$market->name)
@include('marketplace.applications.style')
@include('marketplace.vendors.style')
@section('content')
@php
    $forms = \App\Models\Marketplace\VendorAccount::FORMS;
    $money = static fn ($cents) => $cents === null ? '' : number_format($cents / 100, 2, '.', '');
    $base = route('marketplace.public.organizer.vendors', $market->id);
    $published = $market->status === 'published';
    $canInvite = $editable && !$market->hasCancellationNotice;
    $deskPhoto = app(\App\Services\Marketplace\MarketCovers::class)->display($market, 'card')['src'];
    $invoices = app(\App\Services\Marketplace\BoothInvoices::class);
    $paymentStatus = !$invoices->enabled() ? 'Square setup pending' : ($invoices->binding($market->id) ? 'Square connected' : 'Connect Square');
@endphp
<div class="page-shell mm-call vendor-desk">
    @include('marketplace.partials.organizer-tools', ['deskPage'=>request()->boolean('reminders') ? 'reminders' : 'vendors'])
    <h1>Vendor desk</h1>
    @if($market->hasCancellationNotice)<p class="call-note">Date canceled. Booth assignments and invitations are closed.</p>@endif
    <p><strong>{{ $market->name }}</strong> · {{ $market->dateLabel() }}</p>
    <dl class="vd-totals">
        <div><dt>Reserved</dt><dd>{{ $reserved }}{{ $call->capacity ? ' / '.$call->capacity : '' }}</dd></div>
        <div><dt>Collected</dt><dd>{{ '$'.number_format($active->sum('paid_cents')/100, 2) }}</dd></div>
        <div><dt>Outstanding</dt><dd>{{ '$'.number_format($active->sum(fn ($v) => $v->balanceCents())/100, 2) }}</dd></div>
        <div><dt>Missing forms</dt><dd>{{ $active->sum(fn ($v) => count(array_diff(array_keys($v->outstanding()), ['balance']))) }}</dd></div>
    </dl>
    <div class="vd-connections">
        <a href="{{ route('marketplace.public.organizer.payments',$market->id) }}">{{ $paymentStatus }} ↗</a>
        @if($canInvite)
            <a href="{{ $base }}?reminders=1#reminders">Reminders · {{ $settings['schedule'] ? 'Scheduled' : 'Manual' }}</a>
            <span>{{ $published ? 'Maker inbox' : 'Publish to send notices' }} · {{ $emailEnabled ? 'Email available' : 'Email off' }}</span>
        @endif
    </div>
    @if($canInvite)
        @include('marketplace.vendors.settings')
        <details class="paper vd-invite" @if($untracked->isNotEmpty() || $active->isEmpty()) open @endif>
            <summary>Add a vendor @if($untracked->isNotEmpty()) · {{ $untracked->count() }} ready on your roster @endif</summary>
            <div class="vd-add">
                @foreach(['maker', 'outside'] as $type)
                    @php($linked = $type === 'maker')
                    <form class="form-grid" method="post" action="{{ route('marketplace.public.organizer.vendors.invite', $market->id) }}">
                        @csrf
                        <input type="hidden" name="revision" value="{{ $settings['revision'] }}">
                        @if($linked)
                            <h3>From your roster</h3>
                            @if($untracked->isEmpty())
                                <p>Invite a maker from your <a class="text-link" href="{{ route('marketplace.public.organizer.dashboard', ['date' => $market->id, 'when' => $market->ends_at->isPast() ? 'past' : null]) }}">market dashboard</a> or offer a place in <a class="text-link" href="{{ route('marketplace.public.applications.manage', $market->id) }}#review">applications</a>.</p>
                            @else
                                <label>Maker
                                    <select name="maker_id" required>
                                        <option value="">Choose a maker</option>
                                        @foreach($untracked as $shop)
                                            <option value="{{ $shop->id }}">{{ $shop->name }} · {{ $shop->pivot?->status === 'approved' ? 'Confirmed' : 'Invited' }} {{ $shop->pivot?->booth }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                        @else
                            <h3>Outside vendor</h3>
                            <p class="vd-help">Reserve a space privately. No signup or public shop is created.</p>
                            <label>Business name<input name="name" required maxlength="180"></label>
                            <label>Contact name (optional)<input name="contact_name" maxlength="120"></label>
                            <label>Contact email<input type="email" name="contact_email" required maxlength="254"></label>
                        @endif
                        @if(! $linked || $untracked->isNotEmpty())
                            <div class="vd-fields">
                                <label>Booth<input name="booth" maxlength="100" placeholder="{{ $linked ? 'Keep current' : 'Unassigned' }}"></label>
                                <label>Fee in USD<input name="fee" inputmode="decimal" value="{{ $money($settings['fee_cents']) }}" placeholder="Unset"></label>
                                <label>Due date<input type="date" name="due_on"></label>
                            </div>
                            @if($published && ($linked || $emailEnabled))
                                <p class="vd-help">Send booth details now (optional)</p>
                                @include('marketplace.vendors.channels', ['hasInbox' => $linked])
                            @endif
                            <button class="button compact">{{ $linked ? 'Add maker' : 'Create private offer' }}</button>
                        @endif
                    </form>
                @endforeach
            </div>
        </details>
    @endif
    <section id="records" aria-label="Vendor list">
        <form class="vd-search" method="get" action="{{ $base }}#records">
            <label><span class="vd-sr">Search by name or booth</span><input type="search" name="q" value="{{ $q }}" placeholder="Name or booth" maxlength="120"></label>
            <label><span class="vd-sr">Filter vendors</span>
                <select name="filter">
                    @foreach(['all'=>'All vendors','unpaid'=>'Unpaid balances','forms'=>'Missing forms','hold'=>'Held for payment','closed'=>'Closed offers'] as $value => $label)
                        <option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button compact secondary">Find</button>
            @if($q !== '' || $filter !== 'all')<a class="text-link" href="{{ $base }}#records">Clear</a>@endif
        </form>
        @if($vendors->count())
            <div class="mm-main organizer-records">
                <section class="ms-directory" data-desk-records>
                    <div class="ms-sheet">
                        <div class="ms-captions" aria-hidden="true"><span>Vendor / booth</span><span>Payment</span><span>Due date</span><span>Balance</span></div>
                        @foreach($vendors as $vendor)
                            @include('marketplace.vendors.record')
                        @endforeach
                    </div>
                </section>
            </div>
        @else
            <p>{{ $q || $filter !== 'all' ? 'No vendors match this search.' : ($canInvite ? 'Add your first vendor above to track booth fees and paperwork.' : 'No vendors for this date.') }}</p>
        @endif
        {{ $vendors->links() }}
    </section>
</div>
@endsection
