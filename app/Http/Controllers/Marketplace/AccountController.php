<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\ChannelVariant;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Listing;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Order;
use App\Services\Marketplace\CustomerOrders;
use App\Services\Marketplace\MakerWorkspaces;
use App\Services\Marketplace\MarketPassport;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberHome;
use App\Services\Marketplace\MemberSession;
use App\Services\Marketplace\OrderFeedback;
use App\Services\Marketplace\OrderSupportReceipt;
use App\Services\Marketplace\OrganizerInvites;
use App\Services\Marketplace\SignupAttribution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AccountController extends Controller
{
    public const PATHS = ['shopper' => 'customer', 'maker' => 'maker', 'organizer' => 'market'];

    public function index(Request $request, MarketplaceAccess $access, MakerWorkspaces $workspaces)
    {
        $identity = $access->identity($request);

        $joining = $request->routeIs('marketplace.public.join*');
        $role = self::PATHS[$request->route('path')] ?? (in_array($request->query('role'), self::PATHS, true) ? $request->query('role') : null);
        // Older printed invitations and follow links should open their original destination directly.
        if ($joining && ! $role && $request->hasAny(['maker', 'follow', ...MemberSession::SHOPPER_DESTINATIONS])) {
            $role = 'customer';
        }
        if ($joining && ! $role && $request->session()->has('errors') && in_array(old('role'), self::PATHS, true)) {
            $role = old('role');
        }
        $joinPath = array_search($role, self::PATHS, true);
        $makerClaim = MemberSession::makerClaimIntent(['role' => $role, 'claim_maker' => $request->query('claim_maker')]);
        if ($identity && $makerClaim && ! $request->hasAny(['maker', 'security', ...MemberSession::SHOPPER_DESTINATIONS])) {
            return redirect()->route('marketplace.public.tr.claim', $makerClaim['claim_maker']);
        }
        $resumingPayouts = ! $identity && ! $joining && $role === 'maker'
            && $request->session()->get(MemberSession::PAYOUT_RETURN.'.expires', 0) > now()->timestamp;
        $invitation = $joining && $role === 'maker' && $request->query('via') === 'invite';
        if ($invitation && ! $identity && ! $request->isMethod('HEAD') && ! $request->session()->has('mm_invite_visit')) {
            $market = $request->integer('event');
            $visit = (string) Str::uuid();
            DB::table('marketplace_invite_visits')->insert([
                'visit' => $visit, 'opened_at' => now(),
                'market_id' => $market && DB::table('marketplace_markets')->where('id', $market)->where('status', 'published')->whereNull('superseded_by_market_id')->exists() ? $market : null,
            ]);
            $request->session()->put('mm_invite_visit', $visit);
        }
        $pendingProvider = in_array($request->query('provider'), ['google', 'facebook'], true) ? $request->query('provider') : null;
        if ($pendingProvider && ! \App\Services\Marketplace\CommunityLogin::available($pendingProvider)) {
            $pendingProvider = null;
        }
        $followMaker = ! $identity && $request->boolean('follow') ? $this->returnMaker($request) : null;
        $intent = MemberSession::shopperIntent($request->only(MemberSession::SHOPPER_DESTINATIONS));
        $returnView = $intent['return_to'] ?? null;
        if ($identity && (! $joining || $returnView === 'people') && $role === 'customer' && ! $request->hasAny(['maker', 'security'])
            && ($returnPage = MemberSession::orderReturn($identity, $returnView) ?? MemberSession::profileReturn($identity, $returnView))) {
            return $returnPage;
        }
        $returnItem = null;
        if (! $identity && $role === 'customer' && ! $request->hasAny(['maker', 'security'])) {
            if (isset($intent['return_item'])) {
                $returnItem = Listing::publiclyVisible()->find($intent['return_item'], ['title', 'variant_label']);
            } elseif (isset($intent['return_store'])) {
                $option = ChannelVariant::publiclyVisible()->find($intent['return_store']);
                if ($option?->snapshot['available'] ?? false) {
                    $label = $option->snapshot['option'] ?? null;
                    $returnItem = (object) ['title' => $option->title, 'variant_label' => $label === 'Default Title' ? null : $label];
                }
            }
        }
        if ($identity && ! $joining && $role === 'customer' && ! $request->hasAny(['maker', 'security'])
            && ($browsePage = MemberSession::browseReturn($intent))) {
            return $browsePage;
        }
        $organizerInvitation = $joining && $role === 'market' && in_array($request->query('via'), [OrganizerInvites::LINK['via'], 'organizer_invite'], true)
            && ! $request->hasAny(['claim_market', 'action']);
        if ($organizerInvitation && ! $identity) {
            OrganizerInvites::opened($request);
        }
        $directOrganizerSignup = ! $identity && $request->route('path') === 'organizer' && $request->query('via') === OrganizerInvites::LINK['via'];
        if ($organizerInvitation && ! $directOrganizerSignup && ! $request->filled('provider') && ! $followMaker && ! $request->session()->has('errors')) {
            if ($access->canUseOrganizerApp($request)) {
                return redirect()->route('marketplace.public.organizer.app');
            }

            return response()->view('marketplace.get-app', compact('organizerInvitation'))->header('Cache-Control', 'private, no-store');
        }

        if ($identity && $joining && $role === 'market') {
            $intent = MemberSession::organizerIntent(['role' => $role, ...$request->only('claim_market', 'action')]);
            unset($intent['role']);

            return redirect()->route('marketplace.public.organizer.setup', $intent);
        }
        if ($identity && ! $joining && $role === 'customer' && ! $request->hasAny(['maker', 'security'])
            && ($favorites = MemberSession::favoritesReturn($intent['return_to'] ?? null))) {
            return $favorites;
        }
        $memberHome = $identity ? new MemberHome($request, $identity) : null;
        $shops = $memberHome?->shops ?? collect();
        $makerHome = $memberHome ? $workspaces->home($shops, $memberHome->shop) : null;
        if ($identity && $joining && $role === 'maker') {
            return redirect()->to($makerHome);
        }
        $organizes = $memberHome?->organizes ?? false;
        $profile = $identity ? DB::table('marketplace_customer_profiles')->where('identity_id', $identity->id)
            ->select('town', 'bio', 'interests')->selectRaw('photo is not null as has_photo')->first() : null;
        $followed = $identity ? Maker::where('status', 'approved')
            ->whereIn('id', DB::table('marketplace_maker_follows')->where('identity_id', $identity->id)->select('maker_id'))
            ->orderBy('name')->paginate(12, ['*'], 'makers')->withQueryString()->fragment('following') : null;

        $followedVenues = $identity ? app(\App\Services\Marketplace\MarketFollows::class)->links($identity) : [];
        $activity = $identity ? app(\App\Services\Marketplace\ShopperActivity::class)->forMember($identity) : null;
        $categories = $identity ? app(\App\Services\Marketplace\MarketplaceShopCategories::class)->menu($identity)->pluck('name', 'slug') : collect();
        $interests = $categories->only(json_decode($profile?->interests ?? '[]', true));
        $passport = $identity ? app(MarketPassport::class)->forMember($identity) : null;

        return response()->view('marketplace.account', compact('identity', 'activity', 'categories', 'interests', 'joining', 'role', 'joinPath', 'shops', 'memberHome', 'makerHome', 'organizes', 'profile', 'followed', 'followedVenues', 'followMaker', 'returnItem', 'pendingProvider', 'passport', 'resumingPayouts', 'makerClaim'))->header('Cache-Control', 'private, no-store');
    }

    public function sendForPath(Request $request, string $path)
    {
        $role = self::PATHS[$path];
        $request->merge(['role' => $role, 'entry' => 'signup']);

        return $this->send($request);
    }

    public function send(Request $request)
    {
        $email = strtolower(trim($request->validate([
            'email' => 'required|email:rfc|max:254', 'role' => 'required_unless:entry,signin|nullable|in:customer,maker,market', 'entry' => 'nullable|in:signin,signup',
        ], ['role.required_unless' => 'Choose Shopper, Maker, or Market organizer to continue.'])['email']));

        // Give new and existing addresses the same sign-in response, even when no email was sent.
        if ($request->input('entry') === 'signin' && ! Identity::where('email', $email)->where('active', true)->exists()) {
            return redirect()->route('marketplace.public.account', $this->retryIntent($request))->with('email_step', $this->emailStep($request))
                ->withInput(['email' => $email, 'role' => $this->role($request)])
                ->with('status', 'If you have a market account, check your email for your link.');
        }

        return $this->sendLink($request, $email);
    }

    public function sendLink(Request $request, string $email, ?array $socialLogin = null)
    {
        $token = Str::random(64);
        $link = LoginLink::query()->create(['email' => $email, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(15)]);
        $url = 'https://'.config('marketplace.host').'/account/verify/'.$token;
        if (app()->environment('local') && in_array(config('marketplace.host'), ['127.0.0.1', 'localhost'], true)) {
            $url = $request->getSchemeAndHttpHost().'/account/verify/'.$token;
        }
        $maker = $this->returnMaker($request)?->slug;
        $retryIntent = $this->retryIntent($request);
        // The quick path uses the existing email sign-in. Explicit password setup always wins.
        $quickMaker = ! $socialLogin && $request->input('entry') === 'signup' && $this->role($request) === 'maker'
            && $request->boolean('maker_guide') && $request->boolean('quick_maker')
            && ! $request->boolean('password_setup') && ! $request->filled('claim_maker');
        $context = array_filter([
            'remember_workspace' => $request->input('entry') === 'signup' ? 1 : null,
            'returning' => $request->input('entry') === 'signin' && ! $request->filled('role') ? 1 : null,
            'quick_maker' => $quickMaker ? 1 : null,
            'password_setup' => $request->boolean('password_setup') || (! $quickMaker && ! $socialLogin && $request->input('entry') === 'signup') ? 1 : null,
            'maker' => $maker,
            'role' => $this->role($request) !== 'customer' ? $this->role($request) : null,
            'security' => $request->boolean('security') ? 1 : null,
            ...MemberSession::makerClaimIntent($request->only('role', 'claim_maker')),
            ...MemberSession::shopperIntent($request->only(MemberSession::SHOPPER_DESTINATIONS)),
            ...MemberSession::organizerIntent($request->only('role', 'claim_market', 'action')),
        ]);
        if ($maker && $request->boolean('follow')) {
            $context['follow_key'] = $this->followKey($token, $maker);
        }
        if ($context) {
            $url .= '?'.http_build_query($context);
        }
        rescue(fn () => app(SignupAttribution::class)->issued($request, $link, $this->role($request)));
        try {
            Mail::to($email)->send(new MarketplaceSignInMail($url, isset($context['password_setup'])));
        } catch (\Throwable) {
            $link->delete();

            $retry = $socialLogin ? redirect()->route('marketplace.public.account', $retryIntent) : back();

            return $retry->withInput(['email' => $email, 'role' => $this->role($request)])
                ->withErrors(['email' => 'We could not send your link. Please try again shortly.']);
        }

        if (! $socialLogin) {
            rescue(fn () => app(\App\Services\Marketplace\NightWatchSignup::class)->sent($request, $link));
        }
        $request->session()->flashInput(['email' => $email, 'role' => $this->role($request), ...MemberSession::marketIntent($context)]);
        if ($socialLogin) {
            $request->session()->put('marketplace_link_provider', [...$socialLogin, 'hash' => $link->token_hash]);

            return redirect()->route('marketplace.public.account', $retryIntent)->with('status', 'Check your email and open the link in this browser to connect '.ucfirst($socialLogin['provider']).'.');
        }

        if ($request->boolean('maker_guide') && ! isset($context['claim_maker']) && $request->input('entry') === 'signup' && $request->input('role') === 'maker') {
            return redirect()->route('marketplace.public.sell')->with('maker_link_sent', true)->with('quick_maker', $quickMaker);
        }

        return redirect()->route('marketplace.public.account', $retryIntent)->with('email_step', $this->emailStep($request))->with('status', $request->input('entry') === 'signin' ? 'If you have a market account, check your email for your link.' : 'Check your email for a sign-in link.');
    }

    private function retryIntent(Request $request): array
    {
        $shopper = MemberSession::shopperIntent($request->only(MemberSession::SHOPPER_DESTINATIONS));
        if (isset($shopper['return_clip']) && $request->input('role') === 'customer') {
            $maker = $request->boolean('follow') ? $this->returnMaker($request) : null;

            return ['role' => 'customer', ...$shopper, ...($maker ? ['maker' => $maker->slug, 'follow' => 1] : [])];
        }
        if ((isset($shopper['return_item']) || isset($shopper['return_store']) || isset($shopper['return_to'])) && $request->input('role') === 'customer') {
            return ['role' => 'customer', ...$shopper];
        }

        return [...MemberSession::makerIntent($request->only('role', 'maker')),
            ...MemberSession::makerClaimIntent($request->only('role', 'claim_maker')),
            ...MemberSession::organizerIntent($request->only('role', 'claim_market', 'action')),
            ...$shopper];
    }

    private function emailStep(Request $request): array
    {
        $signup = $request->input('entry') === 'signup';

        return [
            'path' => $signup ? array_search($this->role($request), self::PATHS, true) : null,
            'access' => $request->boolean('password_setup') ? 'reset' : 'email',
            'context' => array_filter([
                ...$this->retryIntent($request),
                'role' => $request->filled('role') ? $this->role($request) : null,
                'maker' => $this->returnMaker($request)?->slug,
                'follow' => $request->boolean('follow') ? 1 : null,
                'security' => $request->boolean('security') ? 1 : null,
            ]),
        ];
    }

    public function verify(Request $request, string $token)
    {
        $link = LoginLink::query()->where('token_hash', hash('sha256', $token))->first();
        if (! $link?->available()) {
            return $this->unavailable($request, $token, $link);
        }

        $followMaker = $this->requestedFollow($request, $token);

        return response()->view('marketplace.verify', ['socialLogin' => $this->socialLogin($request, $link), 'token' => $token, 'followMaker' => $followMaker, 'returnMaker' => $this->returnMaker($request)?->slug, 'role' => $this->role($request), 'security' => $request->boolean('security')])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function consume(Request $request, string $token, MemberSession $sessions)
    {
        [$identity, $link] = DB::transaction(function () use ($token) {
            $link = LoginLink::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
            if (! $link?->available()) {
                return [null, $link];
            }
            $identity = Identity::query()->firstOrCreate(['email' => $link->email], ['active' => true]);
            abort_unless($identity->active, 403);
            $link->forceFill(['consumed_at' => now()])->save();

            return [$identity, $link];
        });

        if (! $identity) {
            return $this->unavailable($request, $token, $link);
        }

        $response = $sessions->afterPrimary($request, $identity, $link, [
            'password_setup' => $request->boolean('password_setup'), 'remember_workspace' => $request->boolean('remember_workspace'),
            'quick_maker' => $request->boolean('quick_maker'),
            'social_login' => $this->socialLogin($request, $link),
            ...MemberSession::makerClaimIntent($request->only('role', 'claim_maker')),
            ...MemberSession::organizerIntent($request->only('role', 'claim_market', 'action')),
            ...MemberSession::shopperIntent($request->only(MemberSession::SHOPPER_DESTINATIONS)),
            'role' => $request->boolean('returning') ? null : $this->role($request), 'maker' => $this->returnMaker($request)?->slug, 'follow_id' => $this->requestedFollow($request, $token)?->id, 'security' => $request->boolean('security'),
        ]);
        rescue(fn () => app(\App\Services\Marketplace\NightWatchSignup::class)->verified($request, $identity, $link));
        if ($identity->wasRecentlyCreated) {
            rescue(fn () => app(SignupAttribution::class)->verified($request, $identity, $link));
        }

        return $response;
    }

    public function signupSource(Request $request, SignupAttribution $attribution)
    {
        $source = $request->input('source');
        abort_unless(is_string($source), 422);
        $attribution->answer($request, $source);

        return $request->expectsJson() ? response()->noContent() : back(303);
    }

    private function unavailable(Request $request, string $token, ?LoginLink $link)
    {
        $context = [];
        if ($link) {
            $context = array_filter([
                'role' => $request->boolean('returning') ? null : $this->role($request),
                'access' => $request->boolean('password_setup') ? 'reset' : null,
                'maker' => $this->returnMaker($request)?->slug,
                'follow' => $this->requestedFollow($request, $token) ? 1 : null,
                'security' => $request->boolean('security') ? 1 : null,
                'provider' => $this->socialLogin($request, $link)['provider'] ?? null,
                ...MemberSession::makerClaimIntent($request->only('role', 'claim_maker')),
                ...MemberSession::organizerIntent($request->only('role', 'claim_market', 'action')),
                ...MemberSession::shopperIntent($request->only(MemberSession::SHOPPER_DESTINATIONS)),
            ]);
        }

        // An expired signup link can predate the account. A password reset would silently send nothing.
        $signup = $link && ! $link->consumed_at && $request->boolean('remember_workspace');
        if ($signup) {
            unset($context['access']);
        }

        return response()->view('marketplace.link-unavailable', [
            'heading' => match (true) {
                $link === null => 'This sign-in link is unavailable.',
                $link->consumed_at !== null => 'This sign-in link was already used.',
                default => 'Your sign-in link has expired.',
            },
            'retryUrl' => route($signup || isset($context['provider']) ? 'marketplace.public.join' : 'marketplace.public.account', $context),
        ], 404)->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function socialLogin(Request $request, LoginLink $link): ?array
    {
        $pending = $request->session()->get('marketplace_link_provider');

        if (! $pending || ! hash_equals($pending['hash'], $link->token_hash)) {
            return null;
        }

        return array_filter([
            'provider' => $pending['provider'], 'subject' => $pending['subject'],
            'photo' => $pending['photo'] ?? null,
            'name' => isset($pending['name']) && is_string($pending['name']) ? Str::squish(Str::limit($pending['name'], 100, '')) : null,
        ], fn ($value) => $value !== null && $value !== '');
    }

    private function followKey(string $token, string $maker): string
    {
        return hash_hmac('sha256', $token.'|follow|'.$maker, config('app.key'));
    }

    private function requestedFollow(Request $request, string $token): ?Maker
    {
        $maker = $this->returnMaker($request);
        $key = $request->input('follow_key');
        if (! $maker || ! is_string($key) || ! hash_equals($this->followKey($token, $maker->slug), $key)) {
            return null;
        }

        return $maker;
    }

    private function role(Request $request): string
    {
        $role = $request->input('role');

        return in_array($role, ['maker', 'market'], true) ? $role : 'customer';
    }

    private function returnMaker(Request $request): ?Maker
    {
        $slug = $request->input('maker');

        return is_string($slug) && strlen($slug) <= 160 && preg_match('/^[a-z0-9-]+$/D', $slug)
            ? Maker::where('status', 'approved')->where('slug', $slug)->first() : null;
    }

    public function logout(Request $request, MemberSession $sessions)
    {
        $sessions->clear($request);

        if ($request->input('return_to') === 'bag') {
            return MemberSession::orderSignIn('bag', 303);
        }

        return redirect('/');
    }

    public function orders(Request $request, MarketplaceAccess $access, CustomerOrders $orders)
    {
        $buyer = $access->identity($request);
        if (! $buyer) {
            return MemberSession::orderSignIn('orders');
        }

        return response()->view('marketplace.orders', $orders->forBuyer($buyer))->header('Cache-Control', 'private, no-store');
    }

    public function order(Request $request, int $id, MarketplaceAccess $access, OrderFeedback $feedback, MarketPassport $passport, OrderSupportReceipt $support)
    {
        $pickup = $request->query('pickup');
        abort_unless($pickup === null || (is_string($pickup) && preg_match('/^[1-9][0-9]{0,17}$/D', $pickup)), 422);
        $identity = $access->identity($request);
        if (! $identity) {
            abort_if($request->expectsJson(), 403);

            return MemberSession::orderSignIn($pickup === null ? 'receipt-'.$id : 'pickup-'.$id.'-'.$pickup);
        }
        $order = Order::forBuyer($identity)->with('lines.maker', 'lines.eventPickup.market', 'lines.returns')->findOrFail($id);
        $pickupItem = $pickup === null ? null : $order->lines->find((int) $pickup);
        abort_if($pickup !== null && ! $pickupItem, 404);
        foreach ($order->lines as $line) {
            $line->setRelation('order', $order);
            $line->eventPickup?->setRelation('line', $line);
        }

        return response()->view('marketplace.order', [
            'order' => $order,
            'pickupItem' => $pickupItem,
            'feedback' => $feedback->forOrder($order, $identity),
            'progress' => $passport->receipt($identity, $order),
            'supportReference' => $support->reference($identity, $id),
            'shopAgain' => app(\App\Services\Marketplace\ShopAgain::class)->available($order, $identity),
            'itemReviews' => app(\App\Services\Marketplace\ProductReviews::class)->forOrder($order, $identity, withDrafts: true),
        ])
            ->header('Cache-Control', 'private, no-store');
    }
}
