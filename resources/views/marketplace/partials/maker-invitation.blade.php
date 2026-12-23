<article class="craft-post maker-invitation-post" id="maker-invitation-{{ $invitation['slot'] }}" data-maker-invitation>
    <header>
        <div class="post-author">
            <img class="craft-avatar" src="{{ ($basketPreview ?? false) ? $marketBrand::mark() : '/images/marketplace/markets-makers-mark.png' }}" alt="" width="36" height="36" loading="lazy">
            <span><strong>{{ \App\Services\Marketplace\MarketplaceBrand::name() }}</strong><small>Promotion</small></span>
        </div>
        <button type="button" data-hide-invitation hidden aria-label="Hide maker invitations for a week">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
        </button>
    </header>
    <a href="{{ route('marketplace.public.sell') }}" class="maker-invitation-link">
        <img src="/images/marketplace/{{ $invitation['image'] }}.webp" alt="" width="1200" height="800" loading="lazy">
        <span>{{ $invitation['caption'] }}</span>
        <strong>Start your maker page
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 12h16m-7-7 7 7-7 7"/></svg>
        </strong>
    </a>
</article>
