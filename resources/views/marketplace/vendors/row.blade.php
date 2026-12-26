@php
    $details = $vendor->details;
    $open = $vendor->active();
    $outstanding = $vendor->outstanding();
    $update = route('marketplace.public.organizer.vendors.update', [$market->id, $vendor->id]);
    $methods = \App\Services\Marketplace\VendorDesk::METHODS;
    $revision = $vendor->revision;
@endphp
<article class="paper vd-row">
    <header class="vd-record">
        <div>
            <h2>{{ $vendor->name }}</h2>
            <span>{{ $vendor->booth ? 'Booth '.$vendor->booth : 'Unassigned' }} · {{ $vendor->maker_id ? 'Maker' : 'Private guest' }}</span>
        </div>
        <span class="vd-tag">{{ $vendor->rosterStatus() }}</span>
    </header>
    @if(isset($balances[$vendor->id]))
        @include('marketplace.series.balance', ['balance' => $balances[$vendor->id], 'staff' => true])
    @endif
    @if($vendor->boothCreditCents())
        <p>Booth credit used · {{ '$'.number_format($vendor->boothCreditCents()/100,2) }}</p>
    @endif
    @if($vendor->needsBoothAgreement())<p>Waiting for the vendor to accept booth terms.</p>@endif
    <p class="vd-record">
        <span>{{ $vendor->fee_cents === null ? 'Fee not set' : '$'.$money($vendor->fee_cents).' fee' }} · {{ '$'.$money($vendor->paid_cents) }} paid</span>
        <strong class="vd-tag {{ $vendor->balanceCents() ? 'vd-warn' : '' }}">{{ $vendor->paymentStatus() }} · {{ '$'.$money($vendor->balanceCents()) }} balance</strong>
    </p>
    @if($open)
        <div class="inline-actions">
            <a class="ms-link" href="{{ route('marketplace.public.organizer.layout', $market->id) }}#vendor-{{ $vendor->maker_id ? 'm'.$vendor->maker_id : 'v'.$vendor->id }}">Booth map &amp; check-in</a>
            @if($vendor->status==='confirmed' && $vendor->maker?->status==='approved')
                <a class="ms-link" href="{{ route('marketplace.public.organizer.messages', ['marketId'=>$market->id,'channel'=>'shop_'.$vendor->id]) }}">Message vendor</a>
            @endif
            <a class="ms-link" href="{{ route('marketplace.public.organizer.payments',$market->id) }}">Booth payments</a>
        </div>
    @endif
    @if($vendor->hold_until)
        <p class="call-note">{{ $vendor->hold_until->isPast() ? 'Past hold deadline' : 'Held until' }} · {{ $vendor->hold_until->timezone($market->timezone)->format('M j, g:i a T') }} · {{ ['manual'=>'Review manually','release'=>'Release if unpaid','waitlist'=>'Waitlist if unpaid'][$details['overdue']] }}</p>
    @endif
    @if($vendor->due_on || count($outstanding))
        <p class="vd-help">{{ $vendor->due_on ? 'Due '.$vendor->due_on->format('M j, Y').' · ' : '' }}{{ implode(' · ', array_diff_key($outstanding, ['balance'=>true])) }}</p>
    @endif

    @if($open && $editable)
        <details>
            <summary>Booth, fee &amp; forms</summary>
            <form class="form-grid" method="post" action="{{ $update }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                <div class="vd-fields">
                    @unless($market->hasCancellationNotice)<label>Booth<input name="booth" value="{{ $vendor->booth }}" maxlength="100"></label>@endunless
                    <label>Fee in USD<input name="fee" inputmode="decimal" value="{{ $money($vendor->fee_cents) }}"></label>
                    <label>Due date<input type="date" name="due_on" value="{{ $vendor->due_on?->toDateString() }}"></label>
                </div>
                <p class="vd-help">Leave the fee blank to clear it. Set it to zero to record a waiver.</p>
                @unless($vendor->accepted_at)
                    @include('marketplace.vendors.policy', ['policy' => $details])
                @endunless
                <div class="vd-fields">
                    @foreach($forms as $code => $label)
                        <label>{{ $label }}
                            <select name="forms[{{ $code }}]">
                                @foreach(\App\Models\Marketplace\VendorAccount::STATES as $state => $text)
                                    <option value="{{ $state }}" @selected(($details['forms'][$code] ?? 'off') === $state)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>
                <button class="button compact" name="action" value="save">Save fee &amp; forms</button>
            </form>
        </details>
    @endif

    <details>
        <summary>Payment ledger</summary>
        @forelse(array_reverse($vendor->ledger ?? []) as $entry)
            <p class="vd-record">
                <span>{{ \Illuminate\Support\Carbon::parse($entry['at'])->timezone($market->timezone)->format('M j, g:i a T') }} · {{ ucfirst($entry['kind']) }} {{ $methods[$entry['method']] ?? ucfirst((string) $entry['method']) }}</span>
                <strong>{{ $entry['cents'] === null ? 'Cleared' : '$'.$money($entry['cents']) }}</strong>
            </p>
        @empty
            <p class="vd-help">No ledger entries yet.</p>
        @endforelse
        @if($editable && (($open && $vendor->balanceCents() && !$vendor->needsBoothAgreement()) || $vendor->paid_cents))
            <form class="form-grid" method="post" action="{{ $update }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                <div class="vd-fields">
                    <label>Amount in USD<input name="amount" required inputmode="decimal" placeholder="0.00"></label>
                    <label>How they paid
                        <select name="method" required>
                            <option value="">Select method</option>
                            @foreach($methods as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
                        </select>
                    </label>
                </div>
                <p class="vd-help">Record only money already exchanged outside this site. Square updates automatically.</p>
                <div class="inline-actions">
                    @if($open && $vendor->balanceCents())<button class="button compact" name="action" value="payment">Record payment</button>@endif
                    @if($vendor->paid_cents)<button class="button compact secondary" name="action" value="refund">Record refund</button>@endif
                </div>
            </form>
        @endif
    </details>
    @includeIf('marketplace.partials.vendor-invoice')
    @if($open && $published && $canInvite)
        <details>
            <summary>Invitation &amp; reminders</summary>
            @unless($vendor->maker_id)
                <p>{{ $vendor->contact_name }} · {{ $vendor->contact_email }}</p>
                <label>Private link for this vendor only
                    <input readonly value="{{ $vendor->privateUrl() }}" onfocus="this.select()">
                </label>
                <form method="post" action="{{ $update }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $revision }}">
                    <button class="text-link" name="action" value="rotate">Invalidate and replace link</button>
                </form>
            @endunless
            @if($vendor->last_notice_at)
                <p class="vd-help">Last notice {{ $vendor->last_notice_at->timezone($market->timezone)->format('M j, g:i a T') }} · {{ implode(' + ', $details['last_channels']) }}
                    @if(in_array('email', $details['last_channels'], true)) ({{ $deliveries->get($details['mail_id']) ?? 'unknown' }}) @endif
                </p>
            @endif
            @if($vendor->maker_id || $emailEnabled)
                <form class="form-grid" method="post" action="{{ $update }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $revision }}">
                    @include('marketplace.vendors.channels', ['hasInbox' => (bool) $vendor->maker_id])
                    <button class="button compact secondary" name="action" value="offer">Send private booth details</button>
                    @if($outstanding)
                        <strong>Or remind about selected items</strong>
                        <div class="call-options">
                            @foreach($outstanding as $code => $text)
                                <label><input type="checkbox" name="items[]" value="{{ $code }}"> {{ $text }}</label>
                            @endforeach
                        </div>
                        <button class="button compact" name="action" value="remind">Send reminder</button>
                    @endif
                </form>
            @endif
        </details>
    @endif
    @if($editable && ($vendor->status === 'invited' || (! $vendor->maker_id && $vendor->status === 'confirmed')))
        <details>
            <summary>Manage reservation</summary>
            <form method="post" class="form-grid" action="{{ $update }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $revision }}">
                @if($vendor->hold_until && $market->starts_at->isFuture())
                    <button class="button compact secondary" name="action" value="extend">Extend by up to {{ $details['hold_hours'] }} hours</button>
                @endif
                @if($vendor->paid_cents)
                    <p>Review the payment and refund before releasing this place.</p>
                @else
                    <p class="vd-help">Releasing this vendor frees the space immediately and closes the current invitation.</p>
                    <div class="inline-actions">
                        @if($vendor->status === 'invited')<button class="button compact secondary" name="action" value="waitlist">Move to waitlist</button>@endif
                        <button class="text-link vd-danger" name="action" value="release">Release space</button>
                    </div>
                @endif
            </form>
        </details>
    @elseif(! $open && $canInvite && ! $vendor->maker_id && $market->starts_at->isFuture())
        <form method="post" action="{{ $update }}">
            @csrf
            <input type="hidden" name="revision" value="{{ $revision }}">
            <button class="button compact secondary" name="action" value="renew">Reserve again with a new link</button>
        </form>
    @endif
</article>
