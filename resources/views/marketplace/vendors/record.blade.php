<details class="mm-record" id="vendor-{{ $vendor->id }}" data-mm-detail="vendor-{{ $vendor->id }}"
         data-mm-status="{{ $vendor->balanceCents() ? 'due' : 'settled' }}">
    <summary>
        <span class="ms-item">
            @include('marketplace.partials.sales-image', ['photo'=>$vendor->maker?->avatarUrl() ?: $deskPhoto, 'fallback'=>'markets'])
            <span><strong>{{ $vendor->name }}</strong><small>{{ $vendor->booth ? 'Booth '.$vendor->booth : 'Unassigned' }} · {{ $vendor->rosterStatus() }}</small></span>
        </span>
        <span><span class="ms-pill">{{ $vendor->paymentStatus() }}</span></span>
        <span>{{ $vendor->due_on ? 'Due '.$vendor->due_on->format('M j') : 'No due date' }}</span>
        <span class="ms-money">{{ is_null($vendor->fee_cents) ? '—' : '$'.$money($vendor->balanceCents()) }}</span>
    </summary>
    <div class="mm-record-body">
        @include('marketplace.vendors.row')
    </div>
</details>
