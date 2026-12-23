@if(($publicMarket ?? app(\App\Services\Marketplace\MarketplaceAccess::class)->publicHost(request()->getHost())) && ! ($guestAccount ?? false) && (! $marketBrand::basket() || $marketBrand::tent()))
    <button type="button" class="mm-invite-button" data-invite-friends aria-haspopup="dialog" hidden>
        <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="9" cy="7" r="3.5"/><path d="M2 20v-1a7 6 0 0 1 14 0v1M19 7v7m-3.5-3.5h7"/></svg>
        Invite friends
    </button>
@endif
