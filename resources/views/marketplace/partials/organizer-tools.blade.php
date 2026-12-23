@once
    @push('head')
        @vite('resources/js/marketplace-organizer-desk.js')
    @endpush
@endonce
@php
    $deskOpen = !$market->hasCancellationNotice && $market->ends_at->isFuture() && in_array($market->status, ['draft', 'published'], true);
    $deskMap = route('marketplace.public.organizer.layout', $market->id);
    $deskVendors = route('marketplace.public.organizer.vendors', $market->id);
    $deskLinks = [
        'dashboard' => ['home', 'Market dashboard', route('marketplace.public.organizer.dashboard', ['date'=>$market->id,'when'=>$market->ends_at->isPast() ? 'past' : null])],
        'applications' => ['pen', 'Applications', route('marketplace.public.applications.manage', $market->id)],
        'vendors' => ['customers', 'Vendor desk', $deskVendors],
        'map' => ['markets', 'Booth map', $market->hasCancellationNotice ? null : $deskMap],
        'payments' => ['fees', 'Booth fees', route('marketplace.public.organizer.payments', $market->id)],
        'reminders' => ['bell', 'Reminders', $deskOpen ? $deskVendors.'?reminders=1#reminders' : null],
        'check-in' => ['pickups', 'Check-in', $market->hasCancellationNotice ? null : $deskMap.'#check-in'],
        'messages' => ['audience', 'Messages', route('marketplace.public.organizer.messages', ['marketId'=>$market->id, 'channel'=>'vendors'])],
        'closeout' => ['orders', 'Closeout', $market->status === 'published' ? route('marketplace.public.organizer.closeout', $market->id) : null],
    ];
@endphp
<nav class="organizer-tools" aria-label="Manage this date">
    @foreach($deskLinks as $deskKey=>[$deskGlyph,$deskName,$deskUrl])
        @if($deskUrl)
            <a href="{{ $deskUrl }}" data-desk="{{ $deskKey }}" @if($deskPage === $deskKey) aria-current="page" @endif>
                @include('marketplace.partials.maker-glyph', ['glyph'=>$deskGlyph])
                <span>{{ $deskName }}</span>
            </a>
        @endif
    @endforeach
</nav>
