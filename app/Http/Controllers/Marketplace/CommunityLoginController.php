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

        return $provider === 'facebook' ? $driver->usingGraphVersion('v27.0')->fields(['id'])->setScopes([]) : $driver->enablePKCE()->setScopes(['openid', 'email']);
    }

    public function start(Request $request, string $provider): RedirectResponse
    {
        $request->session()->forget('marketplace_facebook_email');
        $driver = $this->driver($provider);
        $intent = $request->validate(['role' => 'nullable|in:maker,market,customer', 'entry' => 'nullable|in:signin,signup', 'maker' => 'nullable|string|max:160', 'follow' => 'nullable|boolean', 'claim_market' => 'nullable|integer|min:1']);
        if (($intent['role'] ?? null) === 'market' && $request->input('action') === 'propose') {
            $intent['action'] = 'propose';
        }
        if (empty($intent['role']) && ($intent['entry'] ?? null) !== 'signin') {
            return redirect()->route('marketplace.public.join', ['provider' => $provider, ...$intent]);
        }
        $request->session()->put('marketplace_oauth', ['provider' => $provider, 'expires' => now()->addMinutes(10)->timestamp, 'intent' => $intent]);

        if ($provider === 'google') {
            $driver->with(['prompt' => 'select_account']);
        }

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
                'role' => $intent['role'] ?? $identity->returningRole(), 'remember_workspace' => ($intent['entry'] ?? '') === 'signup', 'maker' => $maker?->slug,
                'claim_market' => $intent['claim_market'] ?? null,
                'action' => $intent['action'] ?? null,
                'follow_id' => ! empty($intent['follow']) ? $maker?->id : null, 'security' => false,
            ]);
        }

        if (empty($intent['role'])) {
            return redirect()->route('marketplace.public.join', ['provider' => $provider, ...array_intersect_key($intent, array_flip(['maker', 'follow', 'claim_market']))])
                ->with('status', 'Choose a workspace to connect this provider to your market account.');
        }

        if ($provider === 'facebook') {
            $request->session()->put('marketplace_facebook_email', ['subject' => $subject, 'intent' => $intent, 'expires' => now()->addMinutes(10)->timestamp]);

            return redirect()->route('marketplace.public.facebook.email');
        }

        $email = strtolower(trim((string) $user->getEmail()));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            return redirect()->route('marketplace.public.account', $intent)->with('status', 'Your provider did not share an email address. Use an email link to join.');
        }

        $request->replace($intent);

        return $accounts->sendLink($request, $email, ['provider' => $provider, 'subject' => $subject]);
    }

    public function facebookEmail(Request $request, AccountController $accounts)
    {
        $pending = $request->session()->get('marketplace_facebook_email');
        if (! $pending || $pending['expires'] <= now()->timestamp) {
            $request->session()->forget('marketplace_facebook_email');

            return $this->retry($pending);
        }

        if ($request->isMethod('get')) {
            return response()->view('marketplace.facebook-email')->header('Cache-Control', 'private, no-store');
        }

        $email = strtolower(trim($request->validate(['email' => 'required|email:rfc|max:254'])['email']));
        $request->session()->forget('marketplace_facebook_email');
        $request->replace($pending['intent']);

        return $accounts->sendLink($request, $email, ['provider' => 'facebook', 'subject' => $pending['subject']]);
    }

    private function retry(?array $attempt): RedirectResponse
    {
        $intent = $attempt['intent'] ?? [];
        $role = $intent['role'] ?? null;
        $destination = $role === 'maker' && ($intent['entry'] ?? null) === 'signin'
            ? ['role' => 'maker', ...MemberSession::makerIntent($intent)]
            : MemberSession::organizerIntent($intent);

        return redirect()->route('marketplace.public.account', $destination)
            ->withInput(['role' => $role])
            ->with('status', 'Social sign-in did not finish. Try again or use an email link.');
    }
}
