<?php

namespace App\Providers;

use App\Models\FieldServiceJob;
use App\Models\FieldServiceTask;
use App\Models\MarketingProfile;
use App\Models\MarketingReviewHistory;
use App\Models\User;
use App\Observers\FieldServiceJobWorkflowObserver;
use App\Observers\FieldServiceTaskWorkflowObserver;
use App\Observers\MarketingProfileWorkflowObserver;
use App\Observers\MarketingReviewHistoryObserver;
use App\Services\Integrations\ConnectionManager;
use App\Services\Integrations\Instagram\InstagramConnector;
use App\Services\Integrations\QuickBooks\QuickBooksConnector;
use App\Services\Onboarding\Rails\DirectOnboardingRailAdapter;
use App\Services\Onboarding\Rails\OnboardingRailAdapterRegistry;
use App\Services\Onboarding\Rails\ShopifyOnboardingRailAdapter;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Keep Laravel's URL service extenders (session, signing and cached
        // routes) and request rebinding while scoping authenticated app links.
        $this->app->singleton('url', function ($app) {
            $routes = $app['router']->getRoutes();
            $app->instance('routes', $routes);
            $request = $app->rebinding('request', fn ($app, $request) => $app['url']->setRequest($request));

            return new \App\Support\Tenancy\WorkspaceUrlGenerator($routes, $request, $app['config']['app.asset_url']);
        });

        $this->app->bind(\App\Services\PointOfSale\SimulatedReader::class, \App\Services\PointOfSale\DatabaseSimulatedReader::class);

        $this->app->singleton(OnboardingRailAdapterRegistry::class, function ($app): OnboardingRailAdapterRegistry {
            return new OnboardingRailAdapterRegistry([
                $app->make(ShopifyOnboardingRailAdapter::class),
                $app->make(DirectOnboardingRailAdapter::class),
            ]);
        });

        // The single registry for per-tenant external-provider connections.
        // QuickBooks is read/import-only for guided Collins Electric launch work.
        $this->app->singleton(ConnectionManager::class, function ($app): ConnectionManager {
            return new ConnectionManager([
                $app->make(QuickBooksConnector::class),
                $app->make(InstagramConnector::class),
            ]);
        });

        // Holds the tenant the current request/job acts for, read by the enforced
        // TenantScope. `scoped` so it is flushed between requests/jobs.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(\App\Services\Team\Operations\OperationsReadTransport::class);
        $this->app->scoped(\App\Services\Team\Studio\EventSquareAllocationFacts::class);
        $this->app->scoped(\App\Services\Team\Studio\EventCustomerReadView::class);
        $this->app->scoped(\App\Services\Marketing\Desk\MarketingReplyContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Keep the design review local. The additional public hostname has its own gate.
        if ($this->app->environment('local', 'testing')) {
            \Illuminate\Support\Facades\View::composer('marketplace.*', static function (\Illuminate\View\View $view): void {
                $view->with('basketPreview', app()->environment('local', 'testing') && config('marketplace.basket_design_preview') === true);
            });
        }
    }

    protected function configureDefaults(): void
    {
        \App\Models\Trajectory\Transaction::observe(\App\Observers\TrajectoryExpenseObserver::class);
        \App\Models\TeamOperationRecord::observe(\App\Observers\TeamSearchObserver::class);
        \Illuminate\Support\Facades\RateLimiter::for('team-search', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(240)->by((string) $request->user()?->id.':'.(string) $request->attributes->get('current_tenant')?->id));
        RateLimiter::for('marketplace-password', fn (Request $request) => [
            Limit::perMinute(20)->by('ip:'.$request->ip()),
            Limit::perMinutes(10, 10)->by('email:'.hash('sha256', strtolower(trim(is_string($request->input('email')) ? $request->input('email') : '')))),
        ]);
        RateLimiter::for('marketplace-sign-in-links', function (Request $request) {
            return Limit::perMinutes(10, 3)->by($request->ip())->response(function (Request $request, array $headers) {
                $minutes = max(1, (int) ceil($headers['Retry-After'] / 60));
                $context = $request->only(['role', 'maker', 'follow', 'claim_market', 'security']);

                return response()->view('marketplace.link-unavailable', [
                    'heading' => 'Please wait before requesting another link.',
                    'message' => 'Check your inbox for your latest sign-in link, or try again in '.$minutes.' '.str('minute')->plural($minutes).'.',
                    'retryUrl' => route('marketplace.public.account', $context),
                ], 429, $headers)->header('Cache-Control', 'private, no-store');
            });
        });
        MarketingReviewHistory::observe(MarketingReviewHistoryObserver::class);
        MarketingProfile::observe(MarketingProfileWorkflowObserver::class);
        \App\Models\MessagingConversationMessage::observe(\App\Observers\MarketingDeskObserver::class);
        \App\Models\CustomerExternalProfile::observe(\App\Observers\MarketingDeskObserver::class);
        MarketingProfile::observe(\App\Observers\MarketingDeskObserver::class);
        FieldServiceJob::observe(FieldServiceJobWorkflowObserver::class);
        FieldServiceTask::observe(FieldServiceTaskWorkflowObserver::class);

        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null
        );

        $this->registerAuthorizationGates();
    }

    protected function registerAuthorizationGates(): void
    {
        Gate::define('manage-landlord-commercial', function (User $user): bool {
            if ($user->getAttribute('is_active') === false) {
                return false;
            }

            $role = strtolower(trim((string) ($user->role ?? '')));
            $allowedRoles = collect((array) config('tenancy.landlord.operator_roles', ['admin']))
                ->map(fn (mixed $candidate): string => strtolower(trim((string) $candidate)))
                ->filter()
                ->values()
                ->all();
            if ($allowedRoles === []) {
                $allowedRoles = ['admin'];
            }

            if (! in_array($role, $allowedRoles, true)) {
                return false;
            }

            $allowedEmails = collect((array) config('tenancy.landlord.operator_emails', []))
                ->map(fn (mixed $candidate): string => strtolower(trim((string) $candidate)))
                ->filter()
                ->values()
                ->all();

            if ($allowedEmails === []) {
                return true;
            }

            $email = strtolower(trim((string) ($user->email ?? '')));

            return $email !== '' && in_array($email, $allowedEmails, true);
        });

        Gate::define('view-tenant-module-store', function (User $user, ?int $tenantId = null): bool {
            if ($user->getAttribute('is_active') === false || $tenantId === null) {
                return false;
            }

            return $user->tenants()->whereKey($tenantId)->exists();
        });

        Gate::define('mutate-tenant-module-store', function (User $user, ?int $tenantId = null): bool {
            if ($user->getAttribute('is_active') === false || ! $user->canAccessMarketing() || $tenantId === null) {
                return false;
            }

            return $user->tenants()->whereKey($tenantId)->exists();
        });

        Gate::define('use-global-search', function (User $user): bool {
            return $user->getAttribute('is_active') !== false;
        });
    }
}
