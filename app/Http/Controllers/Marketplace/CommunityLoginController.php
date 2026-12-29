<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Services\Marketplace\CommunityGoogleProvider;
use App\Services\Marketplace\CommunityLogin;
use App\Services\Marketplace\MarketplacePortrait;
use App\Services\Marketplace\MemberSession;
use Closure;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\FacebookProvider;

class CommunityLoginController extends Controller
{
    public function signup(Request $request, string $path, string $provider): RedirectResponse
    {
        $request->merge(['role' => AccountController::PATHS[$path], 'entry' => 'signup']);

        return $this->start($request, $provider);
    }

    private function driver(string $provider, bool $shopper): AbstractProvider
    {
        abort_unless(CommunityLogin::available($provider), 404);
        $driver = Socialite::buildProvider($provider === 'google' ? CommunityGoogleProvider::class : FacebookProvider::class, CommunityLogin::config($provider));

        if ($provider === 'facebook') {
            return $driver->usingGraphVersion('v27.0')
                ->fields($shopper ? ['id', 'name', 'email', 'picture.width(256).height(256)'] : ['id'])
                ->setScopes($shopper ? ['public_profile', 'email'] : ['public_profile']);
        }

        return $driver->enablePKCE()->setScopes(['openid', 'email']);
    }

    public function start(Request $request, string $provider): RedirectResponse
    {
        $request->session()->forget('marketplace_facebook_email');
        $driver = $this->driver($provider, $request->input('role') === 'customer');
        $intent = $request->validate([
            'role' => 'nullable|in:maker,market,customer',
            'entry' => 'nullable|in:signin,signup',
            'maker' => 'nullable|string|max:160',
            'follow' => 'nullable|boolean',
            'claim_market' => 'nullable|integer|min:1',
            'claim_maker' => 'nullable|integer|min:1',
            'market' => 'nullable|integer|min:1',
            'return_item' => 'nullable|integer|min:1',
            'return_store' => 'nullable|integer|min:1',
            'return_clip' => 'nullable|string|max:30',
            'return_to' => ['nullable', 'string', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! MemberSession::acceptsShopperReturn($value)) {
                    $fail('Choose a valid return destination.');
                }
            }],
        ]);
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
        $session = $request->session();
        $attempt = $session->get('marketplace_oauth');
        if (! $attempt || $attempt['provider'] !== $provider) {
            return $this->retry(null, $provider, 'missing_attempt');
        }
        if ($attempt['expires'] <= now()->timestamp) {
            $session->forget(['marketplace_oauth', 'state', 'code_verifier']);

            return $this->retry($attempt, $provider, 'expired');
        }
        // An old tab returning late must not consume the new tab's state or PKCE verifier.
        $state = $request->query('state');
        if ((! $request->has('error') || $state !== null)
            && (! is_string($state) || $state === '' || ! hash_equals((string) $session->get('state'), $state))) {
            return $this->retry($attempt, $provider, 'state_mismatch');
        }
        $session->forget('marketplace_oauth');
        if ($request->has('error') || ! is_string($request->query('code')) || blank($request->query('code'))) {
            $session->forget(['state', 'code_verifier']);

            return $this->retry($attempt, $provider, $request->query('error') === 'access_denied' ? 'cancelled' : 'no_code');
        }

        try {
            $user = $this->driver($provider, ($attempt['intent']['role'] ?? '') === 'customer')->user();
        } catch (RequestException $failure) {
            $stage = $failure->getRequest()->getMethod() === 'POST' ? 'exchange' : 'profile';
            $error = json_decode((string) $failure->getResponse()?->getBody(), true)['error'] ?? '';
            $reason = in_array($error, ['invalid_client', 'invalid_grant', 'invalid_scope', 'redirect_uri_mismatch'], true)
                ? $error : (string) ($failure->getResponse()?->getStatusCode() ?? 'unreachable');

            return $this->retry($attempt, $provider, $stage.'_'.$reason);
        } catch (\Exception $exception) {
            return $this->retry($attempt, $provider, class_basename($exception));
        } finally {
            $session->forget(['state', 'code_verifier']);
        }
        $subject = (string) $user->getId();
        $name = $this->profileName($user->getName());
        if ($subject === '' || strlen($subject) > 191) {
            return $this->retry($attempt, $provider, 'missing_subject');
        }
        $identityId = DB::table('marketplace_social_logins')->where(['provider' => $provider, 'subject' => $subject])->value('identity_id');
        $intent = $attempt['intent'];
        if ($identityId) {
            $identity = Identity::where('active', true)->findOrFail($identityId);
            $maker = isset($intent['maker']) ? Maker::where('status', 'approved')->where('slug', $intent['maker'])->first() : null;

            return $sessions->afterPrimary($request, $identity, null, [
                'role' => $intent['role'] ?? null, 'remember_workspace' => ($intent['entry'] ?? '') === 'signup', 'maker' => $maker?->slug,
                'claim_market' => $intent['claim_market'] ?? null,
                ...MemberSession::makerClaimIntent($intent),
                ...MemberSession::shopperIntent($intent),
                'action' => $intent['action'] ?? null,
                'follow_id' => ! empty($intent['follow']) ? $maker?->id : null, 'security' => false,
            ]);
        }

        if (empty($intent['role'])) {
            return redirect()->route('marketplace.public.join', ['provider' => $provider, ...array_intersect_key($intent, array_flip(['maker', 'follow', 'claim_market', ...MemberSession::SHOPPER_DESTINATIONS]))])
                ->with('status', 'Choose a workspace to connect this provider to your market account.');
        }

        if ($provider === 'facebook') {
            $shopper = $intent['role'] === 'customer';
            $picture = $shopper ? data_get($user->getRaw(), 'picture.data') : null;
            $request->session()->put('marketplace_facebook_email', [
                'subject' => $subject, 'intent' => $intent, 'expires' => now()->addMinutes(10)->timestamp,
                'name' => $shopper ? $name : null, 'email' => $shopper ? $user->getEmail() : null,
                'photo' => empty($picture['is_silhouette']) ? MarketplacePortrait::facebookUrl($picture['url'] ?? null) : null,
            ]);

            return redirect()->route('marketplace.public.facebook.email');
        }

        $email = strtolower(trim((string) $user->getEmail()));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            return redirect()->route('marketplace.public.account', $intent)->with('status', 'Your provider did not share an email address. Use an email link to join.');
        }

        $request->replace($intent);

        return $accounts->sendLink($request, $email, ['provider' => $provider, 'subject' => $subject, 'name' => ($intent['role'] ?? null) === 'customer' ? $name : null]);
    }

    public function facebookEmail(Request $request, AccountController $accounts)
    {
        $pending = $request->session()->get('marketplace_facebook_email');
        if (! $pending || $pending['expires'] <= now()->timestamp) {
            $request->session()->forget('marketplace_facebook_email');

            return $this->retry($pending, 'facebook', 'expired');
        }

        if ($request->isMethod('get')) {
            return response()->view('marketplace.facebook-email', ['shopper' => $pending['intent']['role'] === 'customer',
                'name' => $pending['name'] ?? null, 'email' => $pending['email'] ?? null, 'photo' => $pending['photo'] ?? null])->header('Cache-Control', 'private, no-store');
        }

        $data = $request->validate(['email' => 'required|email:rfc|max:254', 'name' => 'nullable|string|max:100', 'use_photo' => 'sometimes|boolean']);
        $email = strtolower(trim($data['email']));
        $request->session()->forget('marketplace_facebook_email');
        $request->replace($pending['intent']);

        return $accounts->sendLink($request, $email, ['provider' => 'facebook', 'subject' => $pending['subject'],
            'photo' => ! empty($data['use_photo']) ? ($pending['photo'] ?? null) : null,
            'name' => ($pending['intent']['role'] ?? null) === 'customer' ? $this->profileName($data['name'] ?? null) : null]);
    }

    private function retry(?array $attempt, string $provider, string $reason): RedirectResponse
    {
        $intent = $attempt['intent'] ?? [];
        $role = $intent['role'] ?? null;
        $destination = $role === 'customer' && MemberSession::shopperIntent($intent)
            ? ['role' => 'customer', ...MemberSession::shopperIntent($intent)]
            : ($role === 'maker' && ($intent['entry'] ?? null) === 'signin'
                ? ['role' => 'maker', ...MemberSession::makerIntent($intent), ...MemberSession::makerClaimIntent($intent)]
                : (MemberSession::makerClaimIntent($intent) ?: MemberSession::organizerIntent($intent)));

        if (isset($destination['return_clip'], $intent['maker']) && ! empty($intent['follow'])) {
            $destination += ['maker' => $intent['maker'], 'follow' => 1];
        }

        if ($reason !== 'cancelled') {
            // Exceptions and provider responses can contain credentials. Record only a bounded reason.
            Log::warning('marketplace.social_login.failed', ['provider' => $provider, 'role' => $role, 'reason' => $reason]);
        }
        $name = ucfirst($provider);
        $message = match ($reason) {
            'state_mismatch' => 'This sign-in link is out of date. Finish in your most recent tab or start again here.',
            'expired', 'missing_attempt' => 'Your sign-in session expired. Start again in this browser.',
            'cancelled' => "$name sign-in was canceled. You can continue with email.",
            default => "$name couldn’t finish signing you in. Continue with email below.",
        };
        if ($role === 'maker' && ($intent['entry'] ?? null) === 'signup') {
            return redirect()->route('marketplace.public.join.path', ['path' => 'maker',
                ...MemberSession::marketIntent($intent), ...MemberSession::makerClaimIntent($intent)])
                ->with('status', $message)->with('maker_email_recovery', true);
        }

        return redirect()->route('marketplace.public.account', $destination)
            ->withInput(['role' => $role])->with('status', $message);
    }

    private function profileName(?string $name): ?string
    {
        $name = preg_replace('/\s+/u', ' ', trim((string) $name));
        $name = mb_substr($name, 0, 100);

        return $name === '' ? null : $name;
    }
}
