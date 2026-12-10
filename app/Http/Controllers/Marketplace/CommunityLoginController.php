<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\CommunityGoogleProvider;
use App\Services\Marketplace\CommunityLogin;
use App\Services\Marketplace\MemberSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\FacebookProvider;

class CommunityLoginController extends Controller
{
    private function driver(string $provider): AbstractProvider
    {
        abort_unless(CommunityLogin::available($provider), 404);
        $driver = Socialite::buildProvider($provider === 'google' ? CommunityGoogleProvider::class : FacebookProvider::class, CommunityLogin::config($provider));

        return $provider === 'facebook' ? $driver->usingGraphVersion('v27.0')->fields(['id', 'email'])->setScopes(['email']) : $driver->enablePKCE()->setScopes(['openid', 'email']);
    }

    public function start(Request $request, string $provider): RedirectResponse
    {
        $driver = $this->driver($provider);
        $intent = $request->validate(['role' => 'nullable|in:maker,market,customer', 'maker' => 'nullable|string|max:160', 'follow' => 'nullable|boolean', 'claim_market' => 'nullable|integer|min:1']);
        if (empty($intent['role'])) {
            return redirect()->route('marketplace.public.join', ['provider' => $provider, ...$intent]);
        }
        $request->session()->put('marketplace_oauth', ['provider' => $provider, 'expires' => now()->addMinutes(10)->timestamp, 'intent' => $intent]);

        return $driver->redirect();
    }

    public function callback(Request $request, string $provider, MemberSession $sessions, AccountController $accounts): RedirectResponse
    {
        $attempt = $request->session()->pull('marketplace_oauth');
        if (! $attempt || $attempt['provider'] !== $provider || $attempt['expires'] <= now()->timestamp || $request->has('error')) {
            return $this->retry($attempt);
        }

        try {
            $user = $this->driver($provider)->user();
        } catch (\Exception) {
            return $this->retry($attempt);
        }
        $subject = (string) $user->getId();
        if ($subject === '' || strlen($subject) > 191) {
            return $this->retry($attempt);
        }
        $identityId = DB::table('marketplace_social_logins')->where(['provider' => $provider, 'subject' => $subject])->value('identity_id');
        $intent = $attempt['intent'];
        if ($identityId) {
            $identity = Identity::where('active', true)->findOrFail($identityId);
            $maker = isset($intent['maker']) ? Maker::where('status', 'approved')->where('slug', $intent['maker'])->first() : null;

            return $sessions->afterPrimary($request, $identity, null, [
                'role' => $intent['role'] ?? 'customer', 'maker' => $maker?->slug,
                'claim_market' => $intent['claim_market'] ?? null,
                'follow_id' => ! empty($intent['follow']) ? $maker?->id : null, 'security' => false,
            ]);
        }

        $email = strtolower(trim((string) $user->getEmail()));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            return redirect()->route('marketplace.public.account', $intent)->with('status', 'Your provider did not share an email address. Use an email link to join.');
        }

        $request->replace($intent);

        return $accounts->sendLink($request, $email, ['provider' => $provider, 'subject' => $subject]);
    }

    private function retry(?array $attempt): RedirectResponse
    {
        return redirect()->route('marketplace.public.account')
            ->withInput(['role' => $attempt['intent']['role'] ?? null])
            ->with('status', 'Social sign-in did not finish. Try again or use an email link.');
    }
}
