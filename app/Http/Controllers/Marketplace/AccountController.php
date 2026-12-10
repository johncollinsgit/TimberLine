<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Mail\MarketplaceSignInMail;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\LoginLink;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Order;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MemberSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class AccountController extends Controller
{
    public function index(Request $request, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);

        $joining = $request->routeIs('marketplace.public.join');
        $role = in_array($request->query('role'), ['customer', 'maker', 'market'], true) ? $request->query('role') : null;
        $pendingProvider = in_array($request->query('provider'), ['google', 'facebook'], true) ? $request->query('provider') : null;
        $followMaker = ! $identity && $request->boolean('follow') ? $this->returnMaker($request) : null;
        $shops = $identity?->memberships()->where('active', true)->where('role', 'owner')->with('maker')->get() ?? collect();
        $organizes = $identity && MarketOrganizer::where('identity_id', $identity->id)->where('status', 'approved')->exists();
        $profile = $identity ? DB::table('marketplace_customer_profiles')->where('identity_id', $identity->id)
            ->select('town', 'bio')->selectRaw('photo is not null as has_photo')->first() : null;
        $followed = $identity ? Maker::where('status', 'approved')
            ->whereIn('id', DB::table('marketplace_maker_follows')->where('identity_id', $identity->id)->select('maker_id'))
            ->orderBy('name')->paginate(12, ['*'], 'makers')->withQueryString()->fragment('following') : null;
        $orders = $identity ? Order::where('email_hash', hash('sha256', $identity->email))->latest('id')->paginate(15)->withQueryString()->fragment('orders') : null;

        return response()->view('marketplace.account', compact('identity', 'joining', 'role', 'shops', 'organizes', 'profile', 'followed', 'orders', 'followMaker', 'pendingProvider'))->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request)
    {
        $email = strtolower(trim($request->validate([
            'email' => 'required|email:rfc|max:254', 'role' => 'required|in:customer,maker,market',
        ], ['role.required' => 'Choose Customer, Maker, or Market organizer to continue.'])['email']));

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
        $context = array_filter(['maker' => $maker, 'role' => $this->role($request) !== 'customer' ? $this->role($request) : null, 'security' => $request->boolean('security') ? 1 : null]);
        if ($maker && $request->boolean('follow')) {
            $context['follow_key'] = $this->followKey($token, $maker);
        }
        if ($context) {
            $url .= '?'.http_build_query($context);
        }
        try {
            Mail::to($email)->send(new MarketplaceSignInMail($url));
        } catch (\Throwable) {
            $link->delete();

            return back()->withErrors(['email' => 'We could not send your link. Please try again shortly.']);
        }

        if ($socialLogin) {
            $request->session()->put('marketplace_link_provider', [...$socialLogin, 'hash' => $link->token_hash]);

            return redirect('/account')->with('status', 'Check your email and open the link in this browser to connect '.ucfirst($socialLogin['provider']).'.');
        }

        return redirect('/account')->with('status', 'Check your email for a sign-in link.');
    }

    public function verify(Request $request, string $token)
    {
        $link = LoginLink::query()->where('token_hash', hash('sha256', $token))->whereNull('consumed_at')->where('expires_at', '>', now())->first();
        if (! $link) {
            return response()->view('marketplace.link-unavailable', [], 404);
        }

        $followMaker = $this->requestedFollow($request, $token);

        return view('marketplace.verify', ['socialLogin' => $this->socialLogin($request, $link), 'token' => $token, 'followMaker' => $followMaker, 'returnMaker' => $this->returnMaker($request)?->slug, 'role' => $this->role($request), 'security' => $request->boolean('security')]);
    }

    public function consume(Request $request, string $token, MemberSession $sessions)
    {
        [$identity, $link] = DB::transaction(function () use ($token) {
            $link = LoginLink::query()->where('token_hash', hash('sha256', $token))->whereNull('consumed_at')->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            $identity = Identity::query()->firstOrCreate(['email' => $link->email], ['active' => true]);
            abort_unless($identity->active, 403);
            $link->forceFill(['consumed_at' => now()])->save();

            return [$identity, $link];
        });

        return $sessions->afterPrimary($request, $identity, $link, [
            'social_login' => $this->socialLogin($request, $link),
            'role' => $this->role($request), 'maker' => $this->returnMaker($request)?->slug, 'follow_id' => $this->requestedFollow($request, $token)?->id, 'security' => $request->boolean('security'),
        ]);
    }

    private function socialLogin(Request $request, LoginLink $link): ?array
    {
        $pending = $request->session()->get('marketplace_link_provider');

        return $pending && hash_equals($pending['hash'], $link->token_hash)
            ? ['provider' => $pending['provider'], 'subject' => $pending['subject']] : null;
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

        return redirect('/');
    }

    public function order(Request $request, int $id, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $order = Order::query()->where('email_hash', hash('sha256', $identity->email))->with('lines.maker', 'lines.eventPickup', 'lines.returns')->findOrFail($id);

        return view('marketplace.order', compact('order'));
    }
}
