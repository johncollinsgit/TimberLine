<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Auth\CollinsField;
use App\Support\Auth\GoogleOAuthFailureClassifier;
use App\Support\Auth\PostLoginRedirectResolver;
use App\Support\Tenancy\TenantHostBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect(): RedirectResponse
    {
        if (! $this->ensureGoogleLoginReady('redirect')) {
            return $this->redirectWithGoogleUnavailable();
        }

        try {
            $provider = $this->googleProvider()->scopes(['openid', 'profile', 'email']);
            if ($this->isCollinsSignIn()) {
                $provider->with(['prompt' => 'select_account']);
            }

            return $provider->redirect();
        } catch (Throwable $e) {
            [$errorCode, $errorMessage] = $this->extractGoogleOAuthErrorDetails($e);
            $failureClass = GoogleOAuthFailureClassifier::classify($errorCode, $errorMessage, $e);

            $this->logGoogleOAuthFailure(
                failureClass: $failureClass,
                errorCode: $errorCode,
                errorMessage: $errorMessage,
                phase: 'redirect',
                attempt: 'provider_redirect',
                exception: $e,
            );

            $this->reportUnexpectedOAuthFailure($e, $failureClass);

            return $this->redirectWithGoogleUnavailable();
        }
    }

    public function callback(PostLoginRedirectResolver $postLoginRedirectResolver): RedirectResponse
    {
        if (! $this->ensureGoogleLoginReady('callback')) {
            return $this->redirectWithGoogleUnavailable();
        }

        if (request()->filled('error')) {
            $errorCode = (string) request()->query('error', '');
            $errorMessage = (string) request()->query('error_description', '');
            $failureClass = GoogleOAuthFailureClassifier::classify($errorCode, $errorMessage);

            $this->logGoogleOAuthFailure(
                failureClass: $failureClass,
                errorCode: $errorCode,
                errorMessage: $errorMessage,
                phase: 'callback',
                attempt: 'provider_error_query',
                exception: null,
            );

            if ($this->isCollinsSignIn() && $errorCode === 'access_denied') {
                return $this->returnToCollins('cancelled');
            }

            return $this->redirectWithGoogleError();
        }

        try {
            $googleUser = $this->googleProvider()->user();
        } catch (InvalidStateException $stateException) {
            if (request()->session()->get('everbranch.mobile.authorization_intent.field_web') === true) {
                return $this->redirectWithGoogleError();
            }
            $this->logGoogleOAuthFailure(
                failureClass: GoogleOAuthFailureClassifier::STATE_ERROR,
                errorCode: 'invalid_state',
                errorMessage: $stateException->getMessage(),
                phase: 'callback',
                attempt: 'stateful',
                exception: $stateException,
            );
            $this->reportUnexpectedOAuthFailure($stateException, GoogleOAuthFailureClassifier::STATE_ERROR);

            try {
                $googleUser = $this->googleProvider()
                    ->stateless()
                    ->user();
            } catch (Throwable $fallback) {
                [$errorCode, $errorMessage] = $this->extractGoogleOAuthErrorDetails($fallback);
                $failureClass = GoogleOAuthFailureClassifier::classify($errorCode, $errorMessage, $fallback);

                $this->logGoogleOAuthFailure(
                    failureClass: $failureClass,
                    errorCode: $errorCode,
                    errorMessage: $errorMessage,
                    phase: 'callback',
                    attempt: 'stateless_fallback',
                    exception: $fallback,
                );
                $this->reportUnexpectedOAuthFailure($fallback, $failureClass);

                return $this->redirectWithGoogleError();
            }
        } catch (Throwable $e) {
            [$errorCode, $errorMessage] = $this->extractGoogleOAuthErrorDetails($e);
            $failureClass = GoogleOAuthFailureClassifier::classify($errorCode, $errorMessage, $e);

            $this->logGoogleOAuthFailure(
                failureClass: $failureClass,
                errorCode: $errorCode,
                errorMessage: $errorMessage,
                phase: 'callback',
                attempt: 'stateful',
                exception: $e,
            );
            $this->reportUnexpectedOAuthFailure($e, $failureClass);

            return $this->redirectWithGoogleError();
        }

        Log::info('auth.google.oauth.callback_success', [
            'category' => 'auth.google.oauth',
            'event' => 'callback_success',
            'phase' => 'callback',
            'state_present' => request()->filled('state'),
            'code_present' => request()->filled('code'),
            'email_present' => filled($googleUser->getEmail()),
            'google_id_present' => filled($googleUser->getId()),
        ]);

        $googleId = (string) ($googleUser->getId() ?? '');
        $email = Str::lower(trim((string) ($googleUser->getEmail() ?? '')));
        $name = trim((string) ($googleUser->getName() ?? $googleUser->getNickname() ?? ''));
        $avatar = $googleUser->getAvatar();

        if ($googleId === '' || $email === '') {
            return $this->accountError('Google did not return a usable email address.');
        }

        if (! $this->emailAllowedByDomain($email)) {
            return $this->accountError('That Google account is not allowed for this workspace.');
        }

        $user = User::query()->where('google_id', $googleId)->first();

        if (! $user) {
            $user = User::query()->where('email', $email)->first();
        }

        if ($user && \App\Support\Auth\TrajectoryApp::customerOnly($user)) {
            return $this->accountError('Use the Trajectory app to sign in to this account.');
        }

        if (request()->session()->get('everbranch.mobile.authorization_intent.field_web') === true) {
            $verified = data_get($googleUser->user, 'email_verified', data_get($googleUser->user, 'verified_email', false));
            if ($verified !== true || ! $user || ! $user->is_active || ! $user->hasVerifiedEmail()) {
                return $this->accountError('Use the Google account matching your active, verified Everbranch team account.');
            }

            // Reject an unrelated account before linking it or signing it into the browser.
            if ($this->isCollinsSignIn() && (! CollinsField::allows($user)
                || (filled($user->google_id) && $user->google_id !== $googleId))) {
                return $this->returnToCollins('account');
            }
        }

        if (! $user) {
            if (! config('services.google.auto_provision', true)) {
                return redirect()->route('login')
                    ->withErrors(['email' => 'No Everbranch account exists for that Google email. Ask an administrator to create one.']);
            }

            $user = User::query()->create([
                'name' => $name !== '' ? $name : Str::before($email, '@'),
                'email' => $email,
                'password' => Str::password(32),
                'role' => 'pouring',
                'is_active' => false,
                'requested_via' => 'google',
                'approval_requested_at' => now(),
            ]);
        }

        if ($user->getAttribute('is_active') === false) {
            if ($user->getAttribute('approved_at') === null && (string) ($user->getAttribute('requested_via') ?? '') === 'google') {
                $user->forceFill([
                    'is_active' => true,
                    'approved_at' => now(),
                ])->save();
            } else {
                if ($user->getAttribute('approved_at') === null) {
                    return redirect()->route('login')
                        ->with('status', 'Google account request received. An administrator must approve your access before you can sign in.');
                }

                return redirect()->route('login')
                    ->withErrors(['email' => 'This account is disabled. Contact an administrator.']);
            }
        }

        $user->forceFill([
            'google_id' => $googleId,
            'google_avatar' => is_string($avatar) ? $avatar : null,
            'name' => $user->name ?: ($name !== '' ? $name : $user->name),
            'requested_via' => $user->requested_via ?: 'google',
        ])->save();

        // Trust only Google's explicit verified-email claim for new self-service
        // accounts. Missing/false claims still need the signed email workflow.
        if (! $user->hasVerifiedEmail() && ! $user->tenants()->exists()
            && in_array((string) $user->requested_via, ['google', 'self_service_registration'], true)
            && Str::lower(trim((string) $user->email)) === $email
            && data_get($googleUser->user, 'email_verified', data_get($googleUser->user, 'verified_email', false)) === true) {
            $user->markEmailAsVerified();
        }

        Auth::login($user, remember: true);

        request()->session()->regenerate();

        $target = $postLoginRedirectResolver->resolve(
            request: request(),
            user: $user,
            authMethod: 'google',
        );

        return redirect()->to($target);
    }

    private function accountError(string $message): RedirectResponse
    {
        return $this->isCollinsSignIn()
            ? $this->returnToCollins('account')
            : redirect()->route('login')->withErrors(['email' => $message]);
    }

    private function isCollinsSignIn(): bool
    {
        $intent = request()->session()->get('everbranch.mobile.authorization_intent');

        return ($intent['collins_field'] ?? false) === true && ($intent['auth_method'] ?? null) === 'google';
    }

    private function returnToCollins(string $reason): RedirectResponse
    {
        $intent = request()->session()->pull('everbranch.mobile.authorization_intent');
        request()->session()->forget(['url.intended', 'state']);

        // Use only the registered destination, local reason and client correlation state.
        return redirect()->away(CollinsField::REDIRECT.'#'.http_build_query([
            'sign-in' => $reason,
            'state' => $intent['state'],
        ]));
    }

    protected function redirectWithGoogleError(): RedirectResponse
    {
        if ($this->isCollinsSignIn()) {
            return $this->returnToCollins('failed');
        }

        return redirect()->route('login')
            ->withErrors(['email' => 'Google sign-in failed. Please try again.']);
    }

    protected function redirectWithGoogleUnavailable(): RedirectResponse
    {
        if ($this->isCollinsSignIn()) {
            return $this->returnToCollins('unavailable');
        }

        return redirect()->route('login')
            ->withErrors(['email' => 'Google sign-in is temporarily unavailable. Please use email and password.']);
    }

    protected function googleLoginEnabled(): bool
    {
        return (bool) config('services.google.enabled')
            && filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    protected function ensureGoogleLoginReady(string $phase): bool
    {
        if ($this->googleLoginEnabled()) {
            return true;
        }

        Log::warning('auth.google.oauth.preflight_failed', [
            'category' => 'auth.google.oauth',
            'event' => 'preflight_failed',
            'phase' => $phase,
            'google_login_enabled' => (bool) config('services.google.enabled'),
            'client_id_present' => filled(config('services.google.client_id')),
            'client_secret_present' => filled(config('services.google.client_secret')),
            'redirect_present' => filled(config('services.google.redirect')),
            'state_present' => request()->filled('state'),
            'code_present' => request()->filled('code'),
        ]);

        return false;
    }

    protected function googleProvider(): mixed
    {
        $provider = Socialite::driver('google');
        $redirectOverride = $this->googleRedirectOverride();

        if ($redirectOverride !== null && method_exists($provider, 'redirectUrl')) {
            $provider->redirectUrl($redirectOverride);
        }

        return $provider;
    }

    protected function googleRedirectOverride(): ?string
    {
        if (app()->environment(['local', 'testing'])) {
            return null;
        }

        $canonical = app(TenantHostBuilder::class)->canonicalLandlordUrlForPath('/auth/google/callback');
        $canonical = is_string($canonical) ? trim($canonical) : '';
        if ($canonical === '') {
            return null;
        }

        $configured = trim((string) config('services.google.redirect', ''));
        if ($configured !== '' && ! hash_equals($configured, $canonical)) {
            Log::notice('auth.google.oauth.redirect_uri_override', [
                'category' => 'auth.google.oauth',
                'event' => 'redirect_uri_override',
                'configured_redirect' => $this->sanitizeForLogs($configured),
                'effective_redirect' => $canonical,
            ]);
        }

        return $canonical;
    }

    /**
     * @return array{0:string,1:string}
     */
    protected function extractGoogleOAuthErrorDetails(?Throwable $exception = null): array
    {
        $errorCode = (string) request()->query('error', '');
        $errorMessage = (string) request()->query('error_description', '');

        if ($exception) {
            $exceptionMessage = (string) $exception->getMessage();

            if ($errorCode === '' && preg_match('/"error"\s*:\s*"([^"]+)"/i', $exceptionMessage, $matches)) {
                $errorCode = (string) ($matches[1] ?? '');
            }

            if ($errorMessage === '' && preg_match('/"error_description"\s*:\s*"([^"]+)"/i', $exceptionMessage, $matches)) {
                $errorMessage = (string) ($matches[1] ?? '');
            }

            if ($errorMessage === '') {
                $errorMessage = $exceptionMessage;
            }
        }

        return [$this->sanitizeForLogs($errorCode), $this->sanitizeForLogs($errorMessage)];
    }

    protected function logGoogleOAuthFailure(
        string $failureClass,
        string $errorCode,
        string $errorMessage,
        string $phase,
        string $attempt,
        ?Throwable $exception,
    ): void {
        Log::warning('auth.google.oauth.callback_failure', [
            'category' => 'auth.google.oauth',
            'event' => 'callback_failure',
            'phase' => $phase,
            'attempt' => $attempt,
            'failure_class' => $failureClass,
            'state_present' => request()->filled('state'),
            'code_present' => request()->filled('code'),
            'oauth_error_code' => $errorCode !== '' ? $errorCode : null,
            'oauth_error_message' => $errorMessage !== '' ? $errorMessage : null,
            'exception_class' => $exception ? get_class($exception) : null,
        ]);
    }

    protected function sanitizeForLogs(string $value): string
    {
        $sanitized = $value;
        $sensitiveValues = array_filter([
            (string) config('services.google.client_id', ''),
            (string) config('services.google.client_secret', ''),
            (string) config('services.google_gbp.client_id', ''),
            (string) config('services.google_gbp.client_secret', ''),
        ], static fn (string $candidate): bool => $candidate !== '');

        foreach (array_unique($sensitiveValues) as $sensitiveValue) {
            $sanitized = str_replace($sensitiveValue, '[REDACTED]', $sanitized);
        }

        return $sanitized;
    }

    protected function emailAllowedByDomain(string $email): bool
    {
        $allowed = config('services.google.allowed_domains', []);

        if (! is_array($allowed) || $allowed === []) {
            return true;
        }

        $domain = Str::lower((string) Str::after($email, '@'));

        return in_array($domain, $allowed, true);
    }

    protected function reportUnexpectedOAuthFailure(Throwable $exception, string $failureClass): void
    {
        if ($failureClass !== GoogleOAuthFailureClassifier::UNKNOWN_OAUTH_FAILURE) {
            return;
        }

        report($exception);
    }
}
