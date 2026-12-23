<dialog class="mm-invites" aria-labelledby="invite-heading" data-invite-dialog>
    <div class="mm-invites-inner">
        <header>
            <h2 id="invite-heading">Invite friends</h2>
            <button type="button" data-close aria-label="Close invitations">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </header>
        <fieldset>
            <legend>Who are you inviting?</legend>
            @foreach(\App\Services\Marketplace\MarketplaceInvitations::cards() as $key => $choice)
                <label>
                    <input type="radio" name="invitation-audience" value="{{ $key }}"
                        data-url="{{ $choice['url'] }}" data-title="{{ $choice['title'] }} · {{ $marketBrand::name() }}"
                        data-src="{{ $choice['image'] }}" data-headline="{{ $choice['headline'] }}" data-note="{{ $choice['description'] }}">
                    <span>{{ $choice['label'] }}</span>
                </label>
            @endforeach
        </fieldset>
        <img data-card-image width="1200" height="630" alt="">
        <div class="mm-invite-methods">
            <a data-method="text"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.3c0 4.6-4 8.2-9 8.2a10 10 0 0 1-3.8-.7L3 20.5l1.5-4.6A7.5 7.5 0 0 1 3 11.3C3 6.7 7 3 12 3s9 3.7 9 8.3Z"/><path d="M8 11.5h.2m3.7 0h.2m3.7 0h.2"/></svg>Text</a>
            <a data-method="facebook" target="_blank" rel="noopener noreferrer"><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" stroke="none" d="M22 12a10 10 0 1 0-11.6 9.9V15H8v-3h2.4V9.7c0-2.6 1.5-4 3.9-4 .8 0 1.6.1 2.4.2v2.6h-1.5c-1.2 0-1.7.7-1.7 1.6V12h2.9l-.5 3h-2.4v6.9A10 10 0 0 0 22 12Z"/></svg>Facebook</a>
            <a data-method="whatsapp" target="_blank" rel="noopener noreferrer"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.5a9 9 0 0 1-13.3 8L2.5 21l1.6-5A9 9 0 1 1 21 11.5Z"/><path fill="currentColor" stroke="none" d="M8.2 6.8c.4-.2 1-.3 1.3.2l1.1 2.3c.2.5-.2 1-.9 1.6-.2.2-.1.6.2 1a9 9 0 0 0 3.1 2.6c.6.3 1.2-.8 1.6-1.2.3-.4.6-.3 1-.1l2 1c.7.3.1 1.9-.6 2.4-1 .7-2.3.9-4.5-.2-2.7-1.3-4.2-3.1-5.2-5.1-.9-1.7-.5-3.6.9-4.5Z"/></svg>WhatsApp</a>
            <a data-method="email"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="m3 7 9 6 9-6"/></svg>Email</a>
        </div>
        <div class="mm-invite-controls">
            <button type="button" data-copy>Copy link</button>
            <button type="button" data-native hidden>Share</button>
        </div>
        <input type="text" aria-label="Invitation link" data-manual readonly hidden>
        <small role="status" aria-live="polite"></small>
    </div>
</dialog>
