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
        $role = $this->role($request);
        $shops = $identity?->memberships()->where('active', true)->where('role', 'owner')->with('maker')->get() ?? collect();
        $organizes = $identity && MarketOrganizer::where('identity_id', $identity->id)->where('status', 'approved')->exists();
        $profile = $identity ? DB::table('marketplace_customer_profiles')->where('identity_id', $identity->id)
            ->select('town', 'bio')->selectRaw('photo is not null as has_photo')->first() : null;
        $followed = $identity ? Maker::where('status', 'approved')
            ->whereIn('id', DB::table('marketplace_maker_follows')->where('identity_id', $identity->id)->select('maker_id'))
            ->orderBy('name')->paginate(12, ['*'], 'makers')->withQueryString()->fragment('following') : null;
        $orders = $identity ? Order::where('email_hash', hash('sha256', $identity->email))->latest('id')->paginate(15)->withQueryString()->fragment('orders') : null;

        return response()->view('marketplace.account', compact('identity', 'joining', 'role', 'shops', 'organizes', 'profile', 'followed', 'orders'))->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request)
    {
        $email = strtolower(trim($request->validate(['email' => 'required|email:rfc|max:254'])['email']));
        $token = Str::random(64);
        $link = LoginLink::query()->create(['email' => $email, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes(15)]);
        $url = 'https://'.config('marketplace.host').'/account/verify/'.$token;
        if (app()->environment('local') && in_array(config('marketplace.host'), ['127.0.0.1', 'localhost'], true)) {
            $url = $request->getSchemeAndHttpHost().'/account/verify/'.$token;
        }
        $maker = $this->returnMaker($request);
        $context = array_filter(['maker' => $maker, 'role' => $this->role($request) !== 'customer' ? $this->role($request) : null]);
        if ($context) {
            $url .= '?'.http_build_query($context);
        }
        try {
            Mail::to($email)->send(new MarketplaceSignInMail($url));
        } catch (\Throwable) {
            $link->delete();

            return back()->withErrors(['email' => 'We could not send your link. Please try again shortly.']);
        }

        return redirect('/account')->with('status', 'Check your email for a sign-in link.');
    }

    public function verify(Request $request, string $token)
    {
        $link = LoginLink::query()->where('token_hash', hash('sha256', $token))->whereNull('consumed_at')->where('expires_at', '>', now())->first();
        if (! $link) {
            return response()->view('marketplace.link-unavailable', [], 404);
        }

        return view('marketplace.verify', ['token' => $token, 'returnMaker' => $this->returnMaker($request), 'role' => $this->role($request)]);
    }

    public function consume(Request $request, string $token)
    {
        $identity = DB::transaction(function () use ($token) {
            $link = LoginLink::query()->where('token_hash', hash('sha256', $token))->whereNull('consumed_at')->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            $identity = Identity::query()->firstOrCreate(['email' => $link->email], ['active' => true]);
            abort_unless($identity->active, 403);
            $link->forceFill(['consumed_at' => now()])->save();

            return $identity;
        });
        $request->session()->regenerate();
        $request->session()->put('marketplace_identity', $identity->id);

        $maker = $this->returnMaker($request);
        if ($maker) {
            return redirect()->route('marketplace.public.maker', $maker)->with('status', 'You’re signed in. You can now follow this maker.');
        }

        if ($this->role($request) === 'market') {
            return redirect()->route('marketplace.public.organizer.dashboard');
        }
        if ($this->role($request) === 'maker') {
            $shops = $identity->memberships()->where('active', true)->where('role', 'owner')->limit(2)->pluck('maker_id');
            if ($shops->count() === 1) {
                return redirect()->route('marketplace.public.maker.dashboard', $shops->first());
            }

            return redirect()->route('marketplace.public.sell');
        }

        return redirect('/account')->with('status', 'You’re signed in.');
    }

    private function role(Request $request): string
    {
        $role = $request->input('role');

        return in_array($role, ['maker', 'market'], true) ? $role : 'customer';
    }

    private function returnMaker(Request $request): ?string
    {
        $slug = $request->input('maker');

        return is_string($slug) && strlen($slug) <= 160 && preg_match('/^[a-z0-9-]+$/D', $slug)
            ? Maker::where('status', 'approved')->where('slug', $slug)->value('slug') : null;
    }

    public function logout(Request $request)
    {
        $request->session()->forget('marketplace_identity');
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function order(Request $request, int $id, MarketplaceAccess $access)
    {
        $identity = $access->identity($request);
        abort_unless($identity, 403);
        $order = Order::query()->where('email_hash', hash('sha256', $identity->email))->with('lines.maker', 'lines.eventPickup')->findOrFail($id);

        return view('marketplace.order', compact('order'));
    }
}
