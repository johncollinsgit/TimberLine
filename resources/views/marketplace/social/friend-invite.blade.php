        <div class="friend-invite" data-share-post>
            <button type="button" hidden data-title="Join me on {{ \App\Services\Marketplace\MarketplaceBrand::name() }}">
                @include('marketplace.partials.maker-glyph', ['glyph'=>'share']) Invite friends
            </button>
            <input type="url" readonly aria-label="Invitation link" value="{{ route('marketplace.public.join.path', ['path' => 'shopper', 'return_to' => 'people', 'utm_source' => 'friend']) }}">
            <small role="status"></small>
        </div>
