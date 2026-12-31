<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\CommunityEntry;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\IdentityFactor;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MakerVideo;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberSession
{
    public const SHOPPER_RETURN = '/^(?:following|orders|inbox-[A-Za-z0-9]{24}|reviews|(?:comment|entry|receipt|film|again(?:-session)?|reviewed)-[1-9][0-9]{0,17}|review-[1-9][0-9]{0,17}-[1-9][0-9]{0,17}(?:-edit)?|pickup-[1-9][0-9]{0,17}-[1-9][0-9]{0,17})$/D';

    private const PROFILE_RETURN = '/^profile-([1-9][0-9]{0,17})(?:-(photos|makers|about|shop|markets|following|friends))?$/D';

    public const PAYOUT_RETURN = 'mm_payout_return';

    public const MAKER_ORDERS_RETURN = 'mm_maker_orders_return';

    public const MAKER_PLUS_RETURN = 'mm_maker_plus_return';

    public const SHOPPER_DESTINATIONS = ['market', 'return_item', 'return_store', 'return_clip', 'return_to'];

    private const FAVORITES_RETURN = ['favorites' => [], 'favorites-saved' => ['view' => 'saved'],
        'favorites-liked' => ['view' => 'liked'], 'favorites-makers' => ['view' => 'makers']];

    private const CIRCLE_RETURN = '/^circle-([1-9][0-9]{0,17})$/D';

    private const QUESTIONS_RETURN = '/^questions-(public|vendors)-([1-9][0-9]{0,17})$/D';

    /** A public slug carries the requested shop, never permission to manage it. */
    public static function makerIntent(array $intent): array
    {
        $slug = $intent['maker'] ?? null;

        return ($intent['role'] ?? null) === 'maker' && is_string($slug) && preg_match('/^[a-z0-9-]{1,160}$/D', $slug)
            ? ['role' => 'maker', 'maker' => $slug] : [];
    }

    /** A public listing is a return destination only. Ownership requires a separate, reviewed request. */
    public static function makerClaimIntent(array $intent): array
    {
        $id = $intent['claim_maker'] ?? null;
        if (($intent['role'] ?? null) !== 'maker' || ! (is_int($id) || is_string($id))
            || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            return [];
        }

        return ['role' => 'maker', 'claim_maker' => (int) $id];
    }

    /** Carry only a public organizer destination through sign-in and retries. */
    public static function organizerIntent(array $intent): array
    {
        if (($intent['role'] ?? null) !== 'market') {
            return [];
        }
        $id = $intent['claim_market'] ?? null;
        if ((is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
            return ['role' => 'market', 'claim_market' => (int) $id];
        }

        return ($intent['action'] ?? null) === 'propose' ? ['role' => 'market', 'action' => 'propose'] : [];
    }

    public static function marketIntent(array $intent): array
    {
        $id = $intent['market'] ?? null;
        if ((is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
            return ['market' => (int) $id];
        }

        return [];
    }

    /** Sign-in carries one destination. Recheck access after authentication. Never take a return URL or a shopping action. */
    public static function shopperIntent(array $intent): array
    {
        $market = self::marketIntent($intent);
        if ($market) {
            return $market;
        }

        foreach (['return_item', 'return_store'] as $key) {
            $item = $intent[$key] ?? null;
            if ((is_string($item) || is_int($item)) && filter_var($item, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false) {
                return [$key => (int) $item];
            }
        }

        $clip = $intent['return_clip'] ?? null;
        if (is_string($clip) && preg_match('/^[1-9][0-9]{0,17}-(comments|like|report|follow|shop)$/D', $clip)) {
            return ['return_clip' => $clip];
        }
        $view = $intent['return_to'] ?? null;
        if ($view === 'posts' || self::acceptsShopperReturn($view)) {
            return ['return_to' => $view];
        }
        if (is_string($view) && (isset(self::FAVORITES_RETURN[$view]) || in_array($view, ['top-eight', 'top-eight-add'], true) || preg_match(self::CIRCLE_RETURN, $view))) {
            return ['return_to' => $view];
        }

        return [];
    }

    /** These destinations only open something to browse. They never apply a preference. */
    public static function browseReturn(array $intent): ?RedirectResponse
    {
        if (isset($intent['return_store'])) {
            $option = ChannelVariant::publiclyVisible()->find($intent['return_store']);
            if (! ($option?->snapshot['available'] ?? false)) {
                return redirect()->route('marketplace.public.shop')->with('status', 'That option is no longer available.');
            }

            return redirect()->route('marketplace.public.selected-catalog.visit', $option->id)->withFragment('product-actions');
        }
        if (isset($intent['return_item'])) {
            $listing = Listing::publiclyVisible()->find($intent['return_item']);
            if (! $listing) {
                return redirect()->route('marketplace.public.shop')->with('status', 'That item is no longer available.');
            }

            return redirect()->route('marketplace.public.product', $listing->slug)->withFragment('product-actions');
        }

        return self::returnToClip($intent);
    }

    public static function acceptsShopperReturn(mixed $view): bool
    {
        return is_string($view) && (in_array($view, ['bag', 'people'], true) || preg_match(self::SHOPPER_RETURN, $view) === 1
            || preg_match(self::PROFILE_RETURN, $view) === 1 || preg_match(self::QUESTIONS_RETURN, $view) === 1);
    }

    public static function orderSignIn(string $view, int $status = 302): RedirectResponse
    {
        return redirect()->route('marketplace.public.account', ['role' => 'customer', 'return_to' => $view], $status)
            ->header('Cache-Control', 'private, no-store');
    }

    /** Resolve only a view. Prior quantities, pricing, terms and checkout actions never travel through sign-in. */
    public static function orderReturn(Identity $buyer, ?string $view): ?RedirectResponse
    {
        if ($view === 'people') {
            return redirect()->route('marketplace.public.community.people');
        }
        if ($view === 'bag') {
            return redirect()->route('marketplace.public.cart');
        }
        if ($view && str_starts_with($view, 'inbox-')) {
            return app(ConversationSignIn::class)->restore(request(), $buyer, $view);
        }

        if (in_array($view, ['top-eight', 'top-eight-add'], true)) {
            return redirect()->route('marketplace.public.account.favorites', ['view' => 'makers', 'add' => $view === 'top-eight-add' ? 1 : null]);
        }
        if ($view === 'reviews' && config('marketplace.product_reviews')) {
            return redirect()->route('marketplace.public.reviews.index');
        }
        if ($view === 'orders' || $view === 'reviews') {
            return redirect()->route('marketplace.public.account.orders');
        }
        if ($view && preg_match(self::QUESTIONS_RETURN, $view, $match)) {
            $marketId = (int) $match[2];
            $available = Market::where('status', 'published')->whereNull('superseded_by_market_id')->whereKey($marketId)->exists();
            $authorized = $match[1] === 'public' || MarketAudience::team($marketId)->where('identity_id', $buyer->id)->exists()
                || MarketAudience::vendorDates($buyer)->where('market_id', $marketId)->exists();

            return $available && $authorized
                ? redirect()->route('marketplace.public.market.questions', [$marketId, $match[1]])
                : redirect()->route('marketplace.public.markets')->with('status', 'This discussion is unavailable on this account.');
        }
        if ($view && preg_match(self::CIRCLE_RETURN, $view, $match)) {
            return app(MakerCircles::class)->circles()->where('id', (int) $match[1])->exists()
                ? redirect()->route('marketplace.public.social.circle', $match[1])->withFragment('circle-membership')
                : redirect()->route('marketplace.public.social.hub')->with('status', 'This circle is no longer available.');
        }
        if ($view === 'posts') {
            return to_route('marketplace.public.community.mine');
        }
        if ($view && preg_match('/^reviewed-([1-9][0-9]{0,17})$/D', $view, $match)) {
            $line = config('marketplace.product_reviews') ? app(ProductReviews::class)->publishedAuthorLine($buyer, (int) $match[1]) : null;

            return $line ? redirect()->route('marketplace.public.reviews.show', [$line->order_id, $line->id])
                : redirect()->route('marketplace.public.account.orders')->with('status', 'That review isn’t available on this account.');
        }
        if (! self::acceptsShopperReturn($view) || ! preg_match('/^(?:(receipt|again(?:-session)?)-([1-9][0-9]{0,17})|(review|pickup)-([1-9][0-9]{0,17})-([1-9][0-9]{0,17})(-edit)?)$/D', $view, $match)) {
            return null;
        }

        $line = isset($match[5]) ? (int) $match[5] : null;
        $order = Order::forBuyer($buyer)->find((int) ($match[4] ?? $match[2]), ['id', 'identity_id']);
        if (! $order) {
            return redirect()->route('marketplace.public.account.orders')
                ->with('status', 'That order isn’t available on this account.');
        }
        if (in_array($match[1], ['again', 'again-session'], true) && config('marketplace.shop_again') && $order->identity_id === $buyer->id) {
            return to_route('marketplace.public.account.shop-again', ['id' => $order->id]
                + ($match[1] === 'again-session' ? ['session_expired' => 1] : []));
        }
        if (($match[3] ?? null) === 'pickup') {
            return $order->lines()->whereKey($line)->exists()
                ? redirect()->to(CustomerOrders::pickupUrl($order->id, $line))
                : redirect()->route('marketplace.public.account.order', $order->id)->with('status', 'That pickup item isn’t available on this order.');
        }
        if ($line !== null) {
            if (config('marketplace.product_reviews') && (int) $order->identity_id === $buyer->id
                && $order->lines()->whereKey($line)->exists()) {
                return redirect()->route('marketplace.public.reviews.show', [$order->id, $line, 'edit' => isset($match[6]) ? 1 : null]);
            }

            return redirect()->route('marketplace.public.account.order', $order->id)->with('status', 'That review isn’t available for this order.');
        }

        return redirect()->route('marketplace.public.account.order', $order->id);
    }

    public static function profileReturn(Identity $viewer, ?string $view): ?RedirectResponse
    {
        if (! $view || ! preg_match(self::PROFILE_RETURN, $view, $match)) {
            return null;
        }
        $target = (int) $match[1];
        $community = app(MakerCommunity::class);
        if (! $community->people()->where('p.identity_id', $target)->where('p.discoverable', true)
            ->whereNotIn('p.identity_id', $community->blockedPeople($viewer))->exists()) {
            return redirect()->route('marketplace.public.social.hub')->with('status', 'This profile is no longer available.');
        }

        $profile = redirect()->route('marketplace.public.social.profile', ['person', $target]);

        return isset($match[2]) ? $profile->withFragment($match[2]) : $profile;
    }

    /** A panel is a destination only. A follow still needs the existing verified maker intent. */
    private static function returnToClip(array $destination, ?Maker $followed = null): ?RedirectResponse
    {
        $clip = self::shopperIntent($destination)['return_clip'] ?? null;
        if (! $clip) {
            return null;
        }
        [$id, $panel] = explode('-', $clip);
        if ($followed && $panel !== 'follow') {
            return null;
        }
        $film = MakerVideo::published()->where('format', 'short')
            ->when($followed, fn ($query) => $query->where('maker_id', $followed->id))->find($id);
        if (! $film || ! $film->isPlayable()) {
            return $followed ? null : redirect()->route('marketplace.public.watch')->with('status', 'That clip is no longer available.');
        }

        return redirect()->route('marketplace.public.watch.show', $film->id)->withFragment('resume-'.$panel);
    }

    public function clear(Request $request): void
    {
        app(MarketplacePilotAccess::class)->endSession($request);
        $request->session()->forget([SignupAttribution::LANDING, SignupAttribution::PROMPT, ApplicationHandoff::SESSION, self::MAKER_PLUS_RETURN, 'marketplace_identity', 'marketplace_factor_version', 'marketplace_authenticated_at',
            'marketplace_challenge', 'marketplace_enrollment', 'marketplace_password_setup', 'marketplace_oauth', 'marketplace_facebook_email', 'marketplace_link_provider', 'mm_shopify_signin']);
        $request->session()->regenerate(true);
    }

    public function afterPrimary(Request $request, Identity $identity, ?LoginLink $link, array $destination): RedirectResponse
    {
        // Consume this browser's choice once and carry only the expiry through any second factor.
        $plusUntil = $request->session()->pull(self::MAKER_PLUS_RETURN);
        if (is_int($plusUntil) && ($destination['role'] ?? 'maker') === 'maker') {
            $destination[self::MAKER_PLUS_RETURN] = $plusUntil;
        }
        $factor = IdentityFactor::find($identity->id);
        if ($factor?->getRawOriginal('secret') !== null) {
            // The authenticator consumes this proof once, including for a returning social login.
            $link ??= LoginLink::create(['email' => $identity->email, 'token_hash' => hash('sha256', random_bytes(32)),
                'consumed_at' => now(), 'expires_at' => now()->addMinutes(10)]);
            $this->clear($request);
            $request->session()->put('marketplace_challenge', [
                'identity_id' => $identity->id, 'version' => $factor->version,
                'link_id' => $link->id, 'link_hash' => $link->token_hash,
                'expires' => now()->addMinutes(10)->timestamp, 'destination' => $destination,
            ]);

            return redirect()->route('marketplace.public.account.challenge');
        }

        return $this->signIn($request, $identity, $factor?->version ?? 0, $destination);
    }

    public function signIn(Request $request, Identity $identity, int $version, array $destination): RedirectResponse
    {
        // Resolve an ordinary return only after every factor has passed. A specified destination wins.
        $home = null;
        if (! isset($destination['role'])) {
            $home = new MemberHome($request, $identity);
            $destination['role'] = self::shopperIntent($destination) || ! empty($destination['follow_id']) ? 'customer' : $home->role;
        }
        if ($binding = $destination['social_login'] ?? null) {
            $login = ['provider' => $binding['provider'], 'subject' => $binding['subject']];
            $logins = DB::table('marketplace_social_logins');
            $logins->insertOrIgnore([...$login, 'identity_id' => $identity->id, 'created_at' => now(), 'updated_at' => now()]);
            abort_unless((int) $logins->where($login)->value('identity_id') === $identity->id, 409);
            if ($destination['role'] === 'customer') {
                if (filled($binding['name'] ?? null) && blank($identity->name)) {
                    Identity::whereKey($identity->id)->where(fn ($query) => $query->whereNull('name')->orWhere('name', ''))
                        ->update(['name' => $binding['name']]);
                    $identity->refresh();
                }
                if ($login['provider'] === 'facebook' && isset($binding['photo'])) {
                    app(MarketplacePortrait::class)->importFacebook($identity->id, $binding['photo']);
                }
            }
        }
        $this->clear($request);
        $request->session()->put(['marketplace_identity' => $identity->id, 'marketplace_factor_version' => $version,
            'marketplace_authenticated_at' => now()->timestamp]);

        if (! $home && ! empty($destination['remember_workspace']) && $identity->preferred_workspace === null) {
            Identity::whereKey($identity->id)->whereNull('preferred_workspace')->update(['preferred_workspace' => $destination['role']]);
        }

        if (($visit = $request->session()->pull('mm_invite_visit')) && $destination['role'] === 'maker') {
            unset($destination[self::MAKER_PLUS_RETURN]);
            DB::table('marketplace_invite_visits')->where('visit', $visit)->whereNull('joined_at')->where('opened_at', '>=', now()->subDay())
                ->update(['identity_id' => $identity->id, 'joined_at' => now()]);
        }
        OrganizerInvites::verified($request, $identity, $destination['role'] ?? '');
        $next = $this->destination($request, $identity, $destination, $home);
        if (! empty($destination['password_setup'])) {
            $request->session()->put('marketplace_password_setup', ['id' => $identity->id, 'next' => $next->getTargetUrl(), 'expires' => now()->addMinutes(10)->timestamp]);

            return redirect()->route('marketplace.public.password.setup');
        }

        return $next;
    }

    private function destination(Request $request, Identity $identity, array $destination, ?MemberHome $home): RedirectResponse
    {
        $venueIntent = $request->session()->pull('mm_follow_venue');
        $contactIntent = $request->session()->pull('mm_contact_organizer');
        $picker = $request->session()->pull('mm_shopify_picker');
        $application = $request->session()->pull('mm_application_return');
        $payout = $request->session()->pull(self::PAYOUT_RETURN);
        $orders = $request->session()->pull(self::MAKER_ORDERS_RETURN);
        $review = $request->session()->pull('mm_import_review');
        if ($destination['security']) {
            return redirect()->route('marketplace.public.account.security');
        }
        if (($handle = $request->session()->pull('mm_shopify_disconnect')) && cache()->has('mm-shopify-disconnect:'.hash('sha256', $handle))) {
            return redirect()->route('marketplace.public.channel.disconnect', $handle);
        }
        if (($handle = $request->session()->pull('mm_shopify_link')) && cache()->has('mm-shopify-handoff:'.hash('sha256', $handle))) {
            return redirect()->route('marketplace.public.channel.link', $handle);
        }
        $directory = $request->session()->pull('mm_directory_return');
        if (($claim = self::makerClaimIntent($destination)) && empty($destination['follow_id'])
            && ! self::shopperIntent($destination) && empty($destination['maker'])) {
            return redirect()->route('marketplace.public.tr.claim', $claim['claim_maker']);
        }
        if (($directory['expires'] ?? 0) > now()->timestamp && empty($destination['follow_id']) && ! self::shopperIntent($destination) && empty($destination['maker'])) {
            $id = (int) $directory['target'];
            if (! empty($directory['claim']) && $destination['role'] === 'maker') {
                return redirect()->route('marketplace.public.tr.claim', $id);
            }
            if (empty($directory['claim']) && $destination['role'] === 'customer') {
                return redirect()->route('marketplace.public.tr.connect', $id);
            }
        }
        if (! empty($destination['follow_id'])) {
            $maker = Maker::where('status', 'approved')
                ->whereNotIn('id', app(MakerCommunity::class)->blockedShops($identity))
                ->find($destination['follow_id']);
            if ($maker) {
                app(MakerFollows::class)->follow($identity, $maker);

                if ($destination['role'] === 'customer') {
                    return self::returnToClip($destination, $maker)
                        ?? redirect()->route('marketplace.public.maker', $maker->slug)->with('status', 'You are following '.$maker->name.'.');
                }
            } elseif ($destination['role'] === 'customer') {
                return redirect()->route('marketplace.public.makers');
            }
        }
        if ($destination['role'] === 'customer' && $destination['maker']) {
            return redirect()->route('marketplace.public.maker', $destination['maker'])->with('status', 'You’re signed in. You can now follow this maker.');
        }
        if ($destination['role'] === 'market') {
            $intent = self::organizerIntent($destination);
            unset($intent['role']);
            if ($intent) {
                return redirect()->route('marketplace.public.organizer.setup', $intent);
            }

            return redirect()->route('marketplace.public.organizer.dashboard');
        }
        if ($destination['role'] === 'maker') {
            $home ??= new MemberHome($request, $identity);
            $shops = $home->shops;
            if (($payout['expires'] ?? 0) > now()->timestamp && empty($destination['maker'])) {
                $shop = $shops->where('status', 'approved')->find($payout['maker']);
                if (! $shop) {
                    return redirect()->route('marketplace.public.account')
                        ->with('status', 'Use the account that owns the shop to resume payouts.');
                }

                return redirect()->route('marketplace.public.maker.dashboard', ['id' => $shop->id, 'tab' => 'earnings'])
                    ->withFragment('payout-setup')->with('maker_payout_feedback', ['kind' => 'resumed', 'maker_id' => $shop->id]);
            }
            $editor = $request->session()->pull('mm_video_editor');
            $kit = $request->session()->pull('mm_studio_kit');
            if (($review['expires'] ?? 0) > now()->timestamp && empty($destination['maker']) && ! $editor && ! $kit && ! $orders && ! $picker
                && ! $application && ! $request->session()->has('url.intended')
                && ($shop = $shops->find($review['maker'])) && app(MarketplaceAccess::class)->canPlanMarketDates($request, $shop)) {
                if (! empty($review['guide'])) {
                    return redirect()->route('marketplace.public.maker.guide', $shop->id)->header('Cache-Control', 'private, no-store');
                }

                return redirect()->route('marketplace.public.bring', ['id' => $shop->id, 'review' => 1])
                    ->header('Cache-Control', 'private, no-store');
            }
            if (($kit['expires'] ?? 0) > now()->timestamp && ($shop = $shops->find($kit['maker']))
                && $shop->slug === ($destination['maker'] ?? null) && $shop->status === 'approved'
                && ! $editor && ! $request->session()->has('url.intended') && MakerStudioKit::forOwner($request, $shop)) {
                return redirect()->route('marketplace.public.maker.videos.open-kit', [$shop->id, $kit['target']])
                    ->header('Cache-Control', 'private, no-store');
            }
            if (($editor['expires'] ?? 0) > now()->timestamp
                && ($shop = $shops->find($editor['maker'])) && $shop->slug === ($destination['maker'] ?? null)
                && $shop->status === 'approved' && MakerVideo::invited($shop->id)) {
                if (! $editor['video']) {
                    return redirect()->route('marketplace.public.maker.videos.new',
                        ['id' => $shop->id] + ($editor['format'] === 'long' ? ['format' => 'long'] : []));
                }
                if (MakerVideo::where('maker_id', $shop->id)->editable()->whereKey($editor['video'])->exists()) {
                    return redirect()->route('marketplace.public.maker.videos.edit', [$shop->id, $editor['video']]);
                }
            }
            // Require the same specific sign-in flow in this browser, never a user-supplied return URL.
            if ($application && MarketApplications::previewEnabled() && ($application['expires'] ?? 0) > now()->timestamp
                && ! $request->session()->has('url.intended') && empty($destination['maker']) && empty($destination['follow_id'])
                && ($application['market'] ?? null) === (self::marketIntent($destination)['market'] ?? null)) {
                $event = Market::where('status', 'published')->whereNull('superseded_by_market_id')
                    ->where('starts_at', '>', now())->find($application['market']);
                if ($event && $shops->whereIn('status', ['approved', 'pending'])->isNotEmpty()) {
                    return redirect()->route('marketplace.public.applications.apply', $event->id);
                }
                if ($event && $shops->isEmpty()) {
                    app(ApplicationHandoff::class)->begin($request, $identity, $event);
                }
            }

            if (($orders['expires'] ?? 0) > now()->timestamp && empty($destination['maker']) && empty($destination['follow_id'])
                && ! self::marketIntent($destination) && ! $request->session()->has('url.intended')) {
                $shop = $shops->find($orders['maker']);
                if (! $shop) {
                    return redirect()->route('marketplace.public.account')
                        ->with('status', 'Sign in with the account that owns this shop.');
                }

                return redirect()->route('marketplace.public.maker.dashboard', [
                    'id' => $shop->id, 'tab' => 'orders', 'detail' => $orders['detail'],
                ]);
            }

            if (($destination[self::MAKER_PLUS_RETURN] ?? 0) > now()->timestamp && empty($destination['maker'])
                && empty($destination['follow_id']) && ! self::shopperIntent($destination) && ! $request->session()->has('url.intended')) {
                return redirect()->route('marketplace.public.plus.entry')->header('Cache-Control', 'private, no-store');
            }

            // Only resume a live connection owned by this member. Never accept a return URL.
            if (($picker['expires'] ?? 0) > now()->timestamp && empty($destination['maker']) && empty($destination['follow_id'])
                && ! self::marketIntent($destination) && ! $request->session()->has('url.intended')) {
                $shop = $shops->whereIn('status', ['approved', 'pending'])->find($picker['maker']);
                if ($shop && app(DirectShopifyCatalog::class)->connections($shop, $identity->id)->whereKey($picker['store'])->exists()) {
                    return redirect()->route('marketplace.public.bring', ['id' => $shop->id, 'store' => $picker['store']])
                        ->header('Cache-Control', 'private, no-store');
                }
            }

            if ($shops->isEmpty() && ! empty($destination['quick_maker'])) {
                return redirect()->route('marketplace.public.sell', ['start' => 'quick']);
            }

            return redirect()->to(app(MakerWorkspaces::class)->home($shops, $home->shop, $destination['maker'] ?? null));
        }
        if ($destination['role'] === 'customer' && ($marketId = self::marketIntent($destination)['market'] ?? null)) {
            $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')
                ->where('ends_at', '>', now())->find($marketId);
            if ($market) {
                if (($contactIntent['date'] ?? null) === $marketId && ($contactIntent['expires'] ?? 0) > now()->timestamp) {
                    $date = app(MarketOrganizerChat::class)->contactDate(collect([$market]), $identity);
                    if ($date && ! $date->organizes) {
                        return redirect()->route('marketplace.public.account.contact-organizer', $marketId);
                    }

                    return redirect()->route('marketplace.public.markets.show', $market->slug);
                }

                return redirect()->route('marketplace.public.markets.show', $market->slug)
                    ->with('status', 'You’re signed in. Tap Going to add this market to your plans.');
            }
        }

        if ($destination['role'] === 'customer' && ($page = self::browseReturn(self::shopperIntent($destination)))) {
            return $page;
        }

        if ($destination['role'] === 'customer' && ($community = self::shopperIntent($destination)['return_to'] ?? null)) {
            if ($returnPage = self::orderReturn($identity, $community) ?? self::profileReturn($identity, $community)) {
                return $returnPage;
            }
            if ($favorites = self::favoritesReturn($community)) {
                return $favorites;
            }
            if ($community === 'following') {
                return redirect()->route('marketplace.public.stories', ['feed' => 'following']);
            }

            [$target, $id] = explode('-', $community);
            if ($target === 'film') {
                $film = MakerVideo::published()->where('format', 'long')->find($id);
                if (! $film || ! $film->isPlayable()) {
                    return redirect()->route('marketplace.public.watch')->with('status', 'That video is no longer available.');
                }

                return redirect()->route('marketplace.public.watch.show', ['videoId' => $film->id, 'comments' => $film->id])
                    ->withFragment('video-comments-'.$film->id);
            }
            $entry = CommunityEntry::visible($identity)->forParticipant($identity)->find($id);
            if (! $entry || ($target === 'comment' && $entry->parent_id)) {
                return redirect()->route('marketplace.public.stories')->with('status', 'This discussion is no longer available.');
            }
            if ($entry->parent_id) {
                // The member may see fewer replies than a guest. Resolve the page with their current filters.
                return redirect()->route('marketplace.public.community.permalink', $entry->id);
            }

            return redirect()->route('marketplace.public.community.show', $entry->id)
                ->withFragment($target === 'comment' ? 'add-comment' : 'story-actions-'.$entry->id);
        }

        $venue = $venueIntent['slug'] ?? null;
        if ($destination['role'] === 'customer' && is_string($venue) && ($venueIntent['expires'] ?? 0) > now()->timestamp
            && ($profile = app(MarketFollows::class)->profile($venue))) {
            return redirect()->to($profile['url'])->with('status', 'You’re signed in. Tap Follow market to save this market.');
        }

        if ($home && empty($destination['password_setup']) && ! self::shopperIntent($destination)) {
            return redirect()->to($home->url);
        }

        return redirect('/account')->with('status', 'You’re signed in.');
    }

    public static function favoritesReturn(?string $view): ?RedirectResponse
    {
        return isset(self::FAVORITES_RETURN[$view]) ? to_route('marketplace.public.account.favorites', self::FAVORITES_RETURN[$view]) : null;
    }

    public function recent(Request $request): bool
    {
        return (int) $request->session()->get('marketplace_authenticated_at', 0) > now()->subMinutes(10)->timestamp;
    }
}
