@php
    $contactDate = app(\App\Services\Marketplace\MarketOrganizerChat::class)->contactDate($dates, $planner);
    $externalContact = ! $contactDate && $venue === \App\Services\Marketplace\TravelersRest::VENUE;
@endphp
@if($externalContact || ($contactDate && !$contactDate->organizes))
    <a class="guide-action" href="{{ $externalContact ? 'https://www.travelersrestfarmersmarket.com/contact' : route('marketplace.public.account.contact-organizer', $contactDate->id) }}" @if($externalContact) target="_blank" rel="noopener noreferrer" @endif>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="m3 7 9 6 9-6"/></svg>
        Contact organizer
    </a>
@endif
