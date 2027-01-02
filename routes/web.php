<?php

\Illuminate\Support\Facades\Route::middleware(['auth', 'verified', 'throttle:10,1'])->group(function (): void {
    \Illuminate\Support\Facades\Route::post('/pos/setup/square', [\App\Http\Controllers\PosSquareSetupController::class, 'start'])->name('pos.square.start');
    \Illuminate\Support\Facades\Route::get('/pos/setup/square/callback', [\App\Http\Controllers\PosSquareSetupController::class, 'callback'])->name('pos.square.callback');
});

\Illuminate\Support\Facades\Route::prefix('pos/admin')->middleware(['auth', 'verified', \App\Http\Middleware\ResolvePosTenant::class])->name('pos.admin.')->group(function (): void {
    \Illuminate\Support\Facades\Route::get('/', [\App\Http\Controllers\PosAdminController::class, 'index'])->name('index');
    \Illuminate\Support\Facades\Route::get('/report', [\App\Http\Controllers\PosAdminController::class, 'report'])->name('report');
    \Illuminate\Support\Facades\Route::get('/events', [\App\Http\Controllers\PosAdminController::class, 'events'])->name('events');
    \Illuminate\Support\Facades\Route::get('/stock', [\App\Http\Controllers\StockAdministrationController::class, 'index'])->name('stock.index');
    \Illuminate\Support\Facades\Route::post('/stock', [\App\Http\Controllers\StockAdministrationController::class, 'update'])->middleware('throttle:30,1')->name('stock.update');
    \Illuminate\Support\Facades\Route::post('/items/{item}/adjust', [\App\Http\Controllers\PosAdminController::class, 'adjust'])->where('item', '[a-f0-9]{32}')->name('stock.adjust');
    \Illuminate\Support\Facades\Route::post('/pause', [\App\Http\Controllers\PosAdminController::class, 'pause'])->name('pause');
});

require __DIR__.'/highlevel.php';
require __DIR__.'/marketing-desk.php';
require __DIR__.'/studio-distribution.php';
require __DIR__.'/marketplace.php';
require __DIR__.'/evergrove-market-channel.php';
require __DIR__.'/service-proposals.php';

use App\Http\Controllers\AccountingCommandCenterController;
use App\Http\Controllers\AdminMasterDataController;
use App\Http\Controllers\AgreementProposalController;
use App\Http\Controllers\Auth\ConfirmEmailController;
use App\Http\Controllers\BirthdayEmailComposerController;
use App\Http\Controllers\Birthdays\BirthdayPagesController;
use App\Http\Controllers\ClassSchedulingController;
use App\Http\Controllers\ClientProjectController;
use App\Http\Controllers\ClientProjectTicketController;
use App\Http\Controllers\CustomModuleRequestController;
use App\Http\Controllers\Discovery\BrandDiscoveryController;
use App\Http\Controllers\EquipmentMaintenanceController;
use App\Http\Controllers\EvergroveServiceInquiryController;
use App\Http\Controllers\EvergroveServicesController;
use App\Http\Controllers\FieldServiceController;
use App\Http\Controllers\FieldServiceEstimatorController;
use App\Http\Controllers\FieldServiceResourcesController;
use App\Http\Controllers\FieldServiceWorkforceController;
use App\Http\Controllers\FleetTrackingController;
use App\Http\Controllers\FleetTrackingWebhookController;
use App\Http\Controllers\GlobalSearchController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\Integrations\BouncieConnectionController;
use App\Http\Controllers\Integrations\InstagramConnectionController;
use App\Http\Controllers\Integrations\InstagramWebhookController;
use App\Http\Controllers\Integrations\QuickBooksConnectionController;
use App\Http\Controllers\JarvisPublicPagesController;
use App\Http\Controllers\Landlord\LandlordAgreementController;
use App\Http\Controllers\Landlord\LandlordBranchPreviewController;
use App\Http\Controllers\Landlord\LandlordClientProjectTicketController;
use App\Http\Controllers\Landlord\LandlordCommercialConfigurationController;
use App\Http\Controllers\Landlord\LandlordCustomModuleRequestController;
use App\Http\Controllers\Landlord\LandlordDeveloperDashboardController;
use App\Http\Controllers\Landlord\LandlordDirectInvoiceController;
use App\Http\Controllers\Landlord\LandlordOnboardingJourneyDiagnosticsController;
use App\Http\Controllers\Landlord\LandlordProspectOnboardingController;
use App\Http\Controllers\Landlord\LandlordSearchController;
use App\Http\Controllers\Landlord\LandlordSelfServiceReadinessController;
use App\Http\Controllers\Landlord\LandlordServiceInquiryController;
use App\Http\Controllers\Landlord\LandlordSupportTicketController;
use App\Http\Controllers\Landlord\LandlordTenantDirectoryController;
use App\Http\Controllers\Landlord\LandlordTenantOperationsController;
use App\Http\Controllers\Landlord\LandlordTransactionController;
use App\Http\Controllers\Landlord\LandlordWorkspacePinController;
use App\Http\Controllers\MailboxInboundController;
use App\Http\Controllers\ManagedWebsiteController;
use App\Http\Controllers\Marketing\CandleCashPagesController;
use App\Http\Controllers\Marketing\GoogleBusinessProfileController;
use App\Http\Controllers\Marketing\MarketingAllOptedInSendController;
use App\Http\Controllers\Marketing\MarketingCampaignsController;
use App\Http\Controllers\Marketing\MarketingConsentCaptureController;
use App\Http\Controllers\Marketing\MarketingCustomersController;
use App\Http\Controllers\Marketing\MarketingGroupsController;
use App\Http\Controllers\Marketing\MarketingIdentityReviewController;
use App\Http\Controllers\Marketing\MarketingMessagesController;
use App\Http\Controllers\Marketing\MarketingMessageTemplatesController;
use App\Http\Controllers\Marketing\MarketingModuleStoreController;
use App\Http\Controllers\Marketing\MarketingOperationsController;
use App\Http\Controllers\Marketing\MarketingPagesController;
use App\Http\Controllers\Marketing\MarketingProvidersIntegrationsController;
use App\Http\Controllers\Marketing\MarketingPublicEventController;
use App\Http\Controllers\Marketing\MarketingRecommendationsController;
use App\Http\Controllers\Marketing\MarketingResultsController;
use App\Http\Controllers\Marketing\MarketingSegmentsController;
use App\Http\Controllers\Marketing\MarketingShopifyIntegrationController;
use App\Http\Controllers\Marketing\MarketingShortLinkRedirectController;
use App\Http\Controllers\Marketing\MarketingWishlistController;
use App\Http\Controllers\Marketing\MarketingWishlistShareController;
use App\Http\Controllers\Marketing\ModernForestryAppFeedbackController;
use App\Http\Controllers\Marketing\SendGridInboundWebhookController;
use App\Http\Controllers\Marketing\SendGridWebhookController;
use App\Http\Controllers\Marketing\SesWebhookController;
use App\Http\Controllers\Marketing\TwilioWebhookController;
use App\Http\Controllers\Mobile\ModernForestryProductCatalogController;
use App\Http\Controllers\ModernForestryFundraiserZapierController;
use App\Http\Controllers\Onboarding\CustomerStartHereController;
use App\Http\Controllers\Onboarding\FirstLoginWorkspaceController;
use App\Http\Controllers\Onboarding\OnboardingHarnessController;
use App\Http\Controllers\Onboarding\OnboardingProvisioningApiController;
use App\Http\Controllers\Onboarding\OnboardingWizardApiController;
use App\Http\Controllers\PirateShipBridgeController;
use App\Http\Controllers\PlantInventoryController;
use App\Http\Controllers\PlatformAccessRequestController;
use App\Http\Controllers\PlatformProductPagesController;
use App\Http\Controllers\ProductionReadinessController;
use App\Http\Controllers\PublicBudConversationController;
use App\Http\Controllers\PublicClassSignupController;
use App\Http\Controllers\PublicLegalController;
use App\Http\Controllers\QuickBooksReportsController;
use App\Http\Controllers\SalesChannelController;
use App\Http\Controllers\ShopifyAuthController;
use App\Http\Controllers\ShopifyEmbeddedAiAssistantController;
use App\Http\Controllers\ShopifyEmbeddedAppController;
use App\Http\Controllers\ShopifyEmbeddedCustomerMergeController;
use App\Http\Controllers\ShopifyEmbeddedCustomersController;
use App\Http\Controllers\ShopifyEmbeddedDevelopmentNotesController;
use App\Http\Controllers\ShopifyEmbeddedFundraisingController;
use App\Http\Controllers\ShopifyEmbeddedMessagingController;
use App\Http\Controllers\ShopifyEmbeddedRewardsController;
use App\Http\Controllers\ShopifyEmbeddedSalesTaxReportsController;
use App\Http\Controllers\ShopifyEmbeddedSettingsController;
use App\Http\Controllers\ShopifyEmbeddedSubscriptionsController;
use App\Http\Controllers\ShopifyPrivacyWebhookController;
use App\Http\Controllers\ShopifyProductOptionsController;
use App\Http\Controllers\ShopifyWebhookController;
use App\Http\Controllers\SubscriptionPublicController;
use App\Http\Controllers\SubscriptionStorefrontController;
use App\Http\Controllers\TenantAgreementController;
use App\Http\Controllers\TenantBrandController;
use App\Http\Controllers\TenantEmployeeInvitationController;
use App\Http\Controllers\TenantMailboxController;
use App\Http\Controllers\TenantSupportTicketController;
use App\Http\Controllers\UiPreferencesController;
use App\Http\Controllers\WebsiteCommerceController;
use App\Http\Controllers\WebsiteShopperAccountController;
use App\Http\Controllers\WholesaleApplicationInboxController;
use App\Http\Controllers\WholesaleEmailMessengerController;
use App\Http\Controllers\WikiAdminController;
use App\Http\Controllers\WikiController;
use App\Http\Controllers\WorkspaceDocumentsController;
use App\Http\Middleware\EnsureEvergroveProposalHost;
use App\Livewire\Admin\AdminHome;
use App\Livewire\Admin\Catalog\CostsCrud as AdminCostsCrud;
use App\Livewire\Admin\Catalog\ScentsCrud as AdminScentsCrud;
use App\Livewire\Admin\Catalog\SizesCrud as AdminSizesCrud;
use App\Livewire\Admin\Catalog\WicksCrud as AdminWicksCrud;
use App\Livewire\Admin\ImportRuns as AdminImportRuns;
use App\Livewire\Admin\Oils\OilAbbreviationsCrud as AdminOilAbbreviationsCrud;
use App\Livewire\Admin\Oils\OilBlendsCrud as AdminOilBlendsCrud;
use App\Livewire\Admin\ScentWizard as AdminScentWizard;
use App\Livewire\Admin\Users\UsersIndex as AdminUsersIndex;
use App\Livewire\Admin\Wholesale\CustomScentsCrud as AdminWholesaleCustomScentsCrud;
use App\Livewire\Dashboard\Launchpad as DashboardLaunchpad;
use App\Livewire\Events\Browse as EventsBrowse;
use App\Livewire\Events\BrowseShow as EventsBrowseShow;
use App\Livewire\Events\Create as EventsCreate;
use App\Livewire\Events\Import as EventsImport;
use App\Livewire\Events\ImportMarketBoxPlans as EventsImportMarketBoxPlans;
use App\Livewire\Events\Index as EventsIndex;
use App\Livewire\Events\Show as EventsShow;
use App\Livewire\Inventory\Index as InventoryIndex;
use App\Livewire\Markets\DirectoryIndex as MarketsDirectoryIndex;
use App\Livewire\Markets\EventBrowserShow as MarketsEventBrowserShow;
use App\Livewire\Markets\MarketHistoryShow as MarketsMarketHistoryShow;
use App\Livewire\Markets\MarketPourListBuilder;
use App\Livewire\Markets\MarketPourLists;
use App\Livewire\Markets\MarketPourListShow;
use App\Livewire\Markets\YearOverview as MarketsYearOverview;
use App\Livewire\Pouring\Requests as PourRequests;
use App\Livewire\PouringRoom\AllCandles as PouringAllCandles;
use App\Livewire\PouringRoom\Calendar as PouringCalendar;
use App\Livewire\PouringRoom\OrderDetail as PouringOrderDetail;
use App\Livewire\PouringRoom\StackOrders as PouringStackOrders;
use App\Livewire\PouringRoom\Stacks as PouringStacks;
use App\Livewire\PouringRoom\Timeline as PouringTimeline;
use App\Livewire\Retail\Plan as RetailPlan;
use App\Livewire\Shipping\Orders as ShippingOrders;
use App\Models\Blend;
use App\Models\CandleClubScent;
use App\Models\WholesaleCustomScent;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\Shopify\ShopifyClient;
use App\Services\Shopify\ShopifyEmbeddedAppContext;
use App\Services\Shopify\ShopifyEmbeddedUrlGenerator;
use App\Services\Shopify\ShopifyStores;
use App\Services\Tenancy\ModernForestryAlphaBootstrapService;
use App\Services\Tenancy\TenantCommercialExperienceService;
use App\Services\Tenancy\TenantDisplayLabelResolver;
use App\Services\Tenancy\TenantResolver;
use App\Support\Auth\HomeRedirect;
use App\Support\Tenancy\HostTenantContext;
use App\Support\Wiki\WikiRepository;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

require __DIR__.'/trajectory.php';
require __DIR__.'/rentals.php';

Route::post('/webhooks/modern-forestry/fundraiser-orders', [ModernForestryFundraiserZapierController::class, 'store'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:60,1')
    ->name('modern-forestry.fundraiser-zapier.orders');

$normalizeHost = static function (mixed $value): ?string {
    $host = strtolower(trim((string) $value));
    if ($host === '') {
        return null;
    }

    $host = preg_replace('#^https?://#', '', $host);
    $host = explode('/', (string) $host)[0] ?? '';
    $host = explode(':', (string) $host)[0] ?? '';
    $host = trim((string) $host, '.');

    return $host !== '' ? $host : null;
};

$evergrovePublicHosts = collect((array) config('evergrove.hosts', []))
    ->map(static fn (mixed $host): ?string => $normalizeHost($host))
    ->filter(static fn (?string $host): bool => $host !== null)
    ->unique()
    ->values()
    ->all();

require __DIR__.'/dance-site.php';

Route::get('/', function (
    Request $request,
    EvergroveServicesController $evergroveController,
    ShopifyEmbeddedAppContext $contextService,
    ShopifyEmbeddedAppController $controller,
    TenantResolver $tenantResolver,
    TenantDisplayLabelResolver $displayLabelResolver,
    PlatformProductPagesController $platformPagesController,
    TenantCommercialExperienceService $experienceService,
    ModernForestryAlphaBootstrapService $alphaBootstrapService,
    ManagedWebsiteService $managedWebsites
) use ($evergrovePublicHosts, $normalizeHost) {
    if (\App\Support\Auth\TrajectoryApp::onHost($request)) {
        return redirect()->to(route($request->user() ? 'trajectory.start' : 'trajectory.welcome', absolute: false));
    }

    if ($request->attributes->get('host_tenant_context')?->strategy !== 'managed_website_custom_domain'
        && $contextService->hasPageContext($request)) {
        return $controller->show($request, $contextService, $tenantResolver, $displayLabelResolver, $experienceService, $alphaBootstrapService);
    }

    $requestHost = $normalizeHost($request->getHost()) ?? '';
    if ($requestHost !== '' && in_array($requestHost, $evergrovePublicHosts, true)) {
        return $evergroveController->home();
    }

    // A managed site is opt-in, published-only, and gated independently from
    // tenant host resolution. This does not alter Modern Forestry's Shopify app
    // or Checkout routes because those remain explicit routes and no site exists
    // without a separately entitled, rollout-approved workspace.
    $hostTenant = $request->attributes->get('host_tenant');
    // theeverbranch.com is the Everbranch public home, never a tenant's
    // Website. This keeps a published flagship draft from replacing the
    // platform product page through host-context fallback.
    $isPlatformPublicHost = $requestHost === $normalizeHost((string) config('tenancy.domains.canonical.public_host', ''));
    $isPlatformAppHost = $requestHost === $normalizeHost((string) config('tenancy.domains.canonical.landlord_host', ''));
    // Only platform Home may bypass Website rendering. A resolved Website
    // address that fails its exact host check must retain showPublic's 404.
    if (! $isPlatformPublicHost && ! $isPlatformAppHost && $hostTenant instanceof \App\Models\Tenant && $managedWebsites->publicPage($hostTenant, '') !== null) {
        return app(ManagedWebsiteController::class)->showPublic($request, '', $managedWebsites);
    }

    if (auth()->check()) {
        return redirect()->to(HomeRedirect::pathFor(auth()->user()));
    }

    if ($requestHost !== '' && $requestHost === $normalizeHost((string) config('tenancy.landlord.primary_host', ''))) {
        return redirect()->route('login');
    }

    if ($isPlatformPublicHost) {
        return view('platform.watercolor-home');
    }

    return $platformPagesController->promo($experienceService);
})->name('home');

Route::get('/privacy', [PublicLegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/terms', [PublicLegalController::class, 'terms'])->name('legal.terms');
Route::get('/sms-terms', [PublicLegalController::class, 'sms'])->name('legal.sms');
Route::get('/support', [PublicLegalController::class, 'support'])->name('legal.support');
Route::prefix('jarvis')->name('evergrove.jarvis.')->group(function (): void {
    Route::get('/', [JarvisPublicPagesController::class, 'home'])->name('home');
    Route::get('/privacy', [JarvisPublicPagesController::class, 'privacy'])->name('privacy');
    Route::get('/terms', [JarvisPublicPagesController::class, 'terms'])->name('terms');
});
Route::get('/ready', ProductionReadinessController::class)->name('production.ready');
Route::get('/integrations/quickbooks/disconnected', [QuickBooksConnectionController::class, 'disconnected'])
    ->name('integrations.quickbooks.disconnected');

Route::get('/a/{agreement}/{signature}', [AgreementProposalController::class, 'short'])
    ->middleware([EnsureEvergroveProposalHost::class, 'throttle:60,1'])
    ->whereNumber('agreement')
    ->where('signature', '[a-f0-9]{16}')
    ->name('proposals.short');

Route::middleware([EnsureEvergroveProposalHost::class])->prefix('proposals/{token}')->name('proposals.')->group(function (): void {
    Route::get('/', [AgreementProposalController::class, 'show'])->name('show');
    Route::post('/unlock', [AgreementProposalController::class, 'unlock'])->middleware('throttle:10,1')->name('unlock');
    Route::post('/accept', [AgreementProposalController::class, 'accept'])->middleware('throttle:5,1')->name('accept');
    Route::post('/checkout', [AgreementProposalController::class, 'checkout'])->middleware('throttle:5,1')->name('checkout');
    Route::get('/download', [AgreementProposalController::class, 'download'])->middleware('throttle:20,1')->name('download');
});

Route::get('/join-team', [TenantEmployeeInvitationController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('employee-invitations.show');
Route::post('/join-team', [TenantEmployeeInvitationController::class, 'accept'])
    ->middleware(['auth', 'verified', 'throttle:20,1'])
    ->name('employee-invitations.accept');
Route::post('/join-team/register', [TenantEmployeeInvitationController::class, 'register'])
    ->middleware(['guest', 'throttle:10,1'])
    ->name('employee-invitations.register');

$landlordHosts = collect((array) config('tenancy.landlord.hosts', []))
    ->map(static fn (mixed $host): ?string => $normalizeHost($host))
    ->filter(static fn (?string $host): bool => $host !== null)
    ->unique()
    ->values()
    ->all();
$landlordPrimaryHost = $normalizeHost((string) config('tenancy.landlord.primary_host', '')) ?? '';
if ($landlordPrimaryHost === '' && isset($landlordHosts[0]) && is_string($landlordHosts[0])) {
    $landlordPrimaryHost = $landlordHosts[0];
}
if ($landlordPrimaryHost !== '' && ! in_array($landlordPrimaryHost, $landlordHosts, true)) {
    array_unshift($landlordHosts, $landlordPrimaryHost);
}
$landlordHosts = array_values(array_unique(array_filter($landlordHosts, static fn (string $host): bool => $host !== '')));
$landlordRoutes = static function (): void {
    Route::get('/landlord', [LandlordTenantDirectoryController::class, 'dashboard'])
        ->name('dashboard');
    Route::match(['GET', 'POST'], '/landlord/search', LandlordSearchController::class)
        ->name('search');
    Route::post('/landlord/operator-costs', [LandlordTenantDirectoryController::class, 'storeRecurringCost'])
        ->name('operator-costs.store');
    Route::get('/landlord/transactions', [LandlordTransactionController::class, 'index'])
        ->name('transactions.index');
    Route::post('/landlord/transactions/{receipt}/refund', [LandlordTransactionController::class, 'refund'])
        ->name('transactions.refund');
    Route::get('/landlord/readiness', LandlordSelfServiceReadinessController::class)
        ->name('readiness');
    Route::get('/landlord/developer', LandlordDeveloperDashboardController::class)
        ->name('developer');
    Route::get('/landlord/onboarding/journey', [LandlordOnboardingJourneyDiagnosticsController::class, 'index'])
        ->name('onboarding.journey');
    Route::get('/landlord/onboarding/wizard', \App\Livewire\Onboarding\Wizard::class)
        ->middleware('tenant.access')
        ->name('onboarding.wizard');
    Route::get('/landlord/onboarding/intake', [LandlordOnboardingJourneyDiagnosticsController::class, 'intake'])
        ->name('onboarding.intake');
    Route::get('/landlord/onboarding', [LandlordProspectOnboardingController::class, 'index'])
        ->name('onboarding.prospects.index');
    Route::post('/landlord/onboarding', [LandlordProspectOnboardingController::class, 'store'])
        ->name('onboarding.prospects.store');
    Route::post('/landlord/onboarding/discovery', [LandlordProspectOnboardingController::class, 'discover'])
        ->name('onboarding.prospects.discovery.store');
    Route::patch('/landlord/onboarding/{prospect}', [LandlordProspectOnboardingController::class, 'update'])
        ->name('onboarding.prospects.update');
    Route::post('/landlord/onboarding/{prospect}/drafts', [LandlordProspectOnboardingController::class, 'createOutreachDraft'])
        ->name('onboarding.prospects.drafts.store');
    Route::post('/landlord/onboarding/{prospect}/email-drafts', [LandlordProspectOnboardingController::class, 'createBlankEmailDraft'])
        ->name('onboarding.prospects.email-drafts.store');
    Route::post('/landlord/onboarding/{prospect}/communications', [LandlordProspectOnboardingController::class, 'storeCommunication'])
        ->name('onboarding.prospects.communications.store');
    Route::patch('/landlord/onboarding/{prospect}/communications/{communication}', [LandlordProspectOnboardingController::class, 'updateCommunication'])
        ->name('onboarding.prospects.communications.update');
    Route::post('/landlord/onboarding/{prospect}/communications/{communication}/save', [LandlordProspectOnboardingController::class, 'updateCommunication'])
        ->name('onboarding.prospects.communications.save');
    Route::post('/landlord/onboarding/{prospect}/communications/{communication}/template', [LandlordProspectOnboardingController::class, 'applyTemplateToCommunication'])
        ->name('onboarding.prospects.communications.template');
    Route::patch('/landlord/onboarding/{prospect}/communications/{communication}/sent', [LandlordProspectOnboardingController::class, 'markCommunicationSent'])
        ->name('onboarding.prospects.communications.sent');
    Route::post('/landlord/onboarding/{prospect}/communications/{communication}/send', [LandlordProspectOnboardingController::class, 'sendCommunication'])
        ->name('onboarding.prospects.communications.send');
    Route::get('/landlord/onboarding-export.csv', [LandlordProspectOnboardingController::class, 'export'])
        ->name('onboarding.prospects.export');
    Route::post('/landlord/onboarding/setup-status/{tenant}', [LandlordOnboardingJourneyDiagnosticsController::class, 'updateSetupStatus'])
        ->name('onboarding.setup-status.update');
    Route::get('/landlord/commercial-intent', [LandlordOnboardingJourneyDiagnosticsController::class, 'commercialIntent'])
        ->name('commercial-intent.index');
    Route::post('/landlord/commercial-intent/{tenant}', [LandlordOnboardingJourneyDiagnosticsController::class, 'updateCommercialIntent'])
        ->name('commercial-intent.update');
    Route::get('/landlord/custom-module-requests', [LandlordCustomModuleRequestController::class, 'index'])
        ->name('custom-module-requests.index');
    Route::post('/landlord/custom-module-requests/{customModuleRequest}', [LandlordCustomModuleRequestController::class, 'update'])
        ->name('custom-module-requests.update');
    Route::get('/landlord/client-project-tickets', [LandlordClientProjectTicketController::class, 'index'])
        ->name('client-project-tickets.index');
    Route::post('/landlord/client-project-tickets/{ticket}', [LandlordClientProjectTicketController::class, 'update'])
        ->name('client-project-tickets.update');
    Route::get('/landlord/service-inquiries', [LandlordServiceInquiryController::class, 'index'])
        ->name('service-inquiries.index');
    Route::get('/landlord/messages', [LandlordServiceInquiryController::class, 'index'])
        ->name('messages.index');
    Route::get('/landlord/tickets', [LandlordSupportTicketController::class, 'index'])
        ->name('support-tickets.index');
    Route::get('/landlord/tickets/{ticket}', [LandlordSupportTicketController::class, 'show'])
        ->name('support-tickets.show');
    Route::post('/landlord/tickets/{ticket}/reply', [LandlordSupportTicketController::class, 'reply'])
        ->name('support-tickets.reply');
    Route::patch('/landlord/tickets/{ticket}', [LandlordSupportTicketController::class, 'update'])
        ->name('support-tickets.update');
    Route::post('/landlord/bud-settings/{setting}/review', [LandlordSupportTicketController::class, 'reviewBud'])
        ->name('bud-settings.review');
    Route::post('/landlord/bud-settings/{setting}/ai-review', [LandlordSupportTicketController::class, 'reviewBudAi'])
        ->name('bud-settings.ai-review');
    Route::get('/landlord/commercial', [LandlordCommercialConfigurationController::class, 'index'])
        ->name('commercial.index');
    Route::get('/landlord/branches', LandlordBranchPreviewController::class)
        ->name('branches.index');
    Route::get('/landlord/agreements', [LandlordAgreementController::class, 'index'])->name('agreements.index');
    Route::get('/landlord/invoices', [LandlordDirectInvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/landlord/tenants/{tenant}/invoices/create', [LandlordDirectInvoiceController::class, 'create'])->name('invoices.create');
    Route::post('/landlord/tenants/{tenant}/invoices', [LandlordDirectInvoiceController::class, 'store'])->name('invoices.store');
    Route::get('/landlord/tenants/{tenant}/invoices/{invoice}', [LandlordDirectInvoiceController::class, 'show'])->name('invoices.show');
    Route::get('/landlord/tenants/{tenant}/invoices/{invoice}/edit', [LandlordDirectInvoiceController::class, 'edit'])->name('invoices.edit');
    Route::put('/landlord/tenants/{tenant}/invoices/{invoice}', [LandlordDirectInvoiceController::class, 'update'])->name('invoices.update');
    Route::post('/landlord/tenants/{tenant}/invoices/{invoice}/deliver', [LandlordDirectInvoiceController::class, 'deliver'])->name('invoices.deliver');
    Route::post('/landlord/tenants/{tenant}/invoices/{invoice}/send', [LandlordDirectInvoiceController::class, 'send'])->name('invoices.send');
    Route::post('/landlord/tenants/{tenant}/invoices/{invoice}/reminders/sms', [LandlordDirectInvoiceController::class, 'remindBySms'])->name('invoices.reminders.sms');
    Route::post('/landlord/tenants/{tenant}/invoices/{invoice}/void', [LandlordDirectInvoiceController::class, 'void'])->name('invoices.void');
    Route::get('/landlord/agreements/create', [LandlordAgreementController::class, 'create'])->name('agreements.create');
    Route::post('/landlord/agreements', [LandlordAgreementController::class, 'store'])->name('agreements.store');
    Route::get('/landlord/agreements/{agreement}', [LandlordAgreementController::class, 'show'])->name('agreements.show');
    Route::get('/landlord/agreements/{agreement}/edit', [LandlordAgreementController::class, 'edit'])->name('agreements.edit');
    Route::post('/landlord/agreements/{agreement}/versions', [LandlordAgreementController::class, 'version'])->name('agreements.version');
    Route::post('/landlord/agreements/{agreement}/send', [LandlordAgreementController::class, 'send'])->name('agreements.send');
    Route::post('/landlord/agreements/{agreement}/send-text', [LandlordAgreementController::class, 'sendText'])->name('agreements.send-text');
    Route::post('/landlord/agreements/{agreement}/revoke', [LandlordAgreementController::class, 'revoke'])->name('agreements.revoke');
    Route::post('/landlord/agreements/{agreement}/notes', [LandlordAgreementController::class, 'notes'])->name('agreements.notes');
    Route::post('/landlord/agreements/{agreement}/amendments', [LandlordAgreementController::class, 'amendment'])->name('agreements.amendment');
    Route::post('/landlord/agreements/{agreement}/supplemental-work', [LandlordAgreementController::class, 'supplementalWork'])->name('agreements.supplemental-work');
    Route::post('/landlord/agreements/{agreement}/milestone', [LandlordAgreementController::class, 'milestone'])->name('agreements.milestone');
    Route::post('/landlord/agreements/{agreement}/termination', [LandlordAgreementController::class, 'termination'])->name('agreements.termination');
    Route::post('/landlord/agreements/{agreement}/export', [LandlordAgreementController::class, 'export'])->name('agreements.export');
    Route::get('/landlord/agreements/{agreement}/download', [LandlordAgreementController::class, 'download'])->name('agreements.download');
    Route::get('/landlord/tenants/{tenant}/agreements', [LandlordAgreementController::class, 'forTenant'])->name('tenants.agreements.index');
    Route::get('/landlord/commercial/analytics/tenants', [LandlordCommercialConfigurationController::class, 'tenantAnalyticsTable'])
        ->name('commercial.analytics.tenants');
    Route::get('/landlord/commercial/analytics/activity', [LandlordCommercialConfigurationController::class, 'tenantAnalyticsActivity'])
        ->name('commercial.analytics.activity');
    Route::post('/landlord/commercial/catalog/{type}/upsert', [LandlordCommercialConfigurationController::class, 'upsertCatalogEntry'])
        ->name('commercial.catalog.upsert');
    Route::post('/landlord/commercial/templates/{entryKey}/duplicate', [LandlordCommercialConfigurationController::class, 'duplicateTemplate'])
        ->name('commercial.templates.duplicate');
    Route::post('/landlord/commercial/templates/{entryKey}/state', [LandlordCommercialConfigurationController::class, 'setTemplateState'])
        ->name('commercial.templates.state');
    Route::post('/landlord/commercial/templates/reorder', [LandlordCommercialConfigurationController::class, 'reorderTemplates'])
        ->name('commercial.templates.reorder');
    Route::get('/landlord/tenants', [LandlordTenantDirectoryController::class, 'index'])
        ->name('tenants.index');
    Route::get('/landlord/tenants/easypost', \App\Http\Controllers\Landlord\LandlordEasyPostDirectoryController::class)
        ->name('tenants.easypost');
    Route::get('/landlord/tenants/create', [LandlordTenantDirectoryController::class, 'create'])
        ->name('tenants.create');
    Route::post('/landlord/tenants', [LandlordTenantDirectoryController::class, 'store'])
        ->name('tenants.store');
    Route::match(['put', 'patch'], '/landlord/tenants/{tenant}', [LandlordTenantDirectoryController::class, 'update'])
        ->name('tenants.update');
    Route::delete('/landlord/tenants/{tenant}', [LandlordTenantDirectoryController::class, 'destroy'])
        ->name('tenants.destroy');
    Route::get('/landlord/tenants/{tenant}/blueprint/edit', [LandlordTenantDirectoryController::class, 'editBlueprint'])
        ->name('tenants.blueprint.edit');
    Route::match(['put', 'patch'], '/landlord/tenants/{tenant}/blueprint', [LandlordTenantDirectoryController::class, 'updateBlueprint'])
        ->name('tenants.blueprint.update');
    Route::match(['put', 'delete'], '/landlord/tenants/{tenant}/pin', LandlordWorkspacePinController::class)
        ->name('tenants.pin');
    Route::get('/landlord/tenants/{tenant}', [LandlordTenantDirectoryController::class, 'show'])
        ->name('tenants.show');
    Route::put('/landlord/tenants/{tenant}/presentation', [\App\Http\Controllers\Landlord\LandlordWorkspacePresentationController::class, 'update'])
        ->name('tenants.presentation.update');
    Route::post('/landlord/tenants/{tenant}/forms/templates/{templateKey}', [LandlordTenantDirectoryController::class, 'provisionFormFromTemplate'])
        ->name('tenants.forms.templates.provision');
    Route::post('/landlord/tenants/{tenant}/role', [LandlordTenantDirectoryController::class, 'updateRole'])
        ->name('tenants.role.update');
    Route::post('/landlord/tenants/{tenant}/type', [LandlordTenantDirectoryController::class, 'updateType'])
        ->name('tenants.type.update');
    Route::post('/landlord/tenants/{tenant}/modules', [LandlordTenantDirectoryController::class, 'updateModules'])
        ->name('tenants.modules.update');
    Route::post('/landlord/tenants/{tenant}/users/remove', [LandlordTenantDirectoryController::class, 'removeUser'])
        ->name('tenants.users.remove');
    Route::post('/landlord/tenants/select', [LandlordTenantOperationsController::class, 'selectTenant'])
        ->name('tenants.select');
    Route::post('/landlord/tenants/{tenant}/operations/export', [LandlordTenantOperationsController::class, 'export'])
        ->name('tenants.operations.export');
    Route::post('/landlord/tenants/{tenant}/operations/restore', [LandlordTenantOperationsController::class, 'restore'])
        ->name('tenants.operations.restore');
    Route::post('/landlord/tenants/{tenant}/operations/customers/modify', [LandlordTenantOperationsController::class, 'modifyCustomer'])
        ->name('tenants.operations.customers.modify');
    Route::post('/landlord/tenants/{tenant}/operations/customers/archive', [LandlordTenantOperationsController::class, 'archiveCustomer'])
        ->name('tenants.operations.customers.archive');
    Route::get('/landlord/tenants/{tenant}/operations/exports/{action}', [LandlordTenantOperationsController::class, 'downloadExport'])
        ->name('tenants.operations.exports.download');
    Route::post('/landlord/tenants/{tenant}/commercial/plan', [LandlordCommercialConfigurationController::class, 'assignTenantPlan'])
        ->name('tenants.commercial.plan');
    Route::post('/landlord/tenants/{tenant}/commercial/entitlements/{moduleKey}', [LandlordCommercialConfigurationController::class, 'updateTenantModuleEntitlement'])
        ->name('tenants.commercial.entitlements.update');
    Route::post('/landlord/tenants/{tenant}/commercial/override', [LandlordCommercialConfigurationController::class, 'updateTenantCommercialOverride'])
        ->name('tenants.commercial.override');
    Route::post('/landlord/tenants/{tenant}/commercial/modules/{moduleKey}', [LandlordCommercialConfigurationController::class, 'updateTenantModuleState'])
        ->name('tenants.commercial.modules.update');
    Route::post('/landlord/tenants/{tenant}/commercial/addons/{addonKey}', [LandlordCommercialConfigurationController::class, 'updateTenantAddonState'])
        ->name('tenants.commercial.addons.update');
    Route::post('/landlord/tenants/{tenant}/commercial/billing/stripe/customer-sync', [LandlordCommercialConfigurationController::class, 'syncTenantStripeCustomer'])
        ->name('tenants.commercial.billing.stripe.customer-sync');
    Route::post('/landlord/tenants/{tenant}/commercial/billing/stripe/subscription-prep', [LandlordCommercialConfigurationController::class, 'syncTenantStripeSubscriptionPrep'])
        ->name('tenants.commercial.billing.stripe.subscription-prep');
    Route::post('/landlord/tenants/{tenant}/commercial/billing/stripe/subscription-live-sync', [LandlordCommercialConfigurationController::class, 'syncTenantStripeLiveSubscription'])
        ->name('tenants.commercial.billing.stripe.subscription-live-sync');
    Route::post('/landlord/tenants/{tenant}/commercial/billing/stripe/fulfillment-reconcile', [LandlordCommercialConfigurationController::class, 'reconcileTenantStripeFulfillment'])
        ->name('tenants.commercial.billing.stripe.fulfillment-reconcile');
};

if ($landlordPrimaryHost !== '') {
    Route::domain($landlordPrimaryHost)
        ->middleware(['auth', 'verified', 'landlord.operator'])
        ->name('landlord.')
        ->group($landlordRoutes);
}

Route::get('/rewards', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.rewards', [], false, $request));
})->name('shopify.embedded.rewards');
Route::get('/rewards/earn', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.rewards.earn', [], false, $request));
})->name('shopify.embedded.rewards.earn');
Route::get('/rewards/redeem', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.rewards.redeem', [], false, $request));
})->name('shopify.embedded.rewards.redeem');
Route::get('/rewards/referrals', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.rewards.referrals', [], false, $request));
})->name('shopify.embedded.rewards.referrals');
Route::get('/rewards/birthdays', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.rewards.birthdays', [], false, $request));
})->name('shopify.embedded.rewards.birthdays');
Route::get('/rewards/vip', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.rewards.vip', [], false, $request));
})->name('shopify.embedded.rewards.vip');
Route::get('/rewards/notifications', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.rewards.notifications', [], false, $request));
})->name('shopify.embedded.rewards.notifications');
Route::get('/customers', [ShopifyEmbeddedCustomersController::class, 'redirectLegacyToManage'])->name('shopify.embedded.customers');
Route::get('/customers/manage', [ShopifyEmbeddedCustomersController::class, 'redirectLegacyToManage'])->name('shopify.embedded.customers.manage');
Route::get('/customers/segments', [ShopifyEmbeddedCustomersController::class, 'redirectLegacyToSegments'])->name('shopify.embedded.customers.segments');
Route::get('/customers/activity', [ShopifyEmbeddedCustomersController::class, 'redirectLegacyToActivity'])->name('shopify.embedded.customers.activity');
Route::get('/customers/imports', [ShopifyEmbeddedCustomersController::class, 'redirectLegacyToImports'])->name('shopify.embedded.customers.imports');
Route::get('/customers/questions', [ShopifyEmbeddedCustomersController::class, 'redirectLegacyToImports'])->name('shopify.embedded.customers.questions');
Route::get('/customers/manage/{marketingProfile}', [ShopifyEmbeddedCustomersController::class, 'redirectLegacyToDetail'])->name('shopify.embedded.customers.detail');
Route::get('/messaging', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.messaging', [], false, $request));
})->name('shopify.embedded.messaging');
Route::get('/messaging/analytics', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.messaging.analytics', [], false, $request));
})->name('shopify.embedded.messaging.analytics');
Route::get('/messaging/setup', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.messaging.setup', [], false, $request));
})->name('shopify.embedded.messaging.setup');
Route::get('/messaging/responses', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.messaging.responses', [], false, $request));
})->name('shopify.embedded.messaging.responses');
Route::get('/assistant', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.assistant.start', [], false, $request));
})->name('shopify.embedded.assistant');
Route::get('/assistant/opportunities', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.assistant.opportunities', [], false, $request));
})->name('shopify.embedded.assistant.opportunities');
Route::get('/assistant/drafts', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.assistant.drafts', [], false, $request));
})->name('shopify.embedded.assistant.drafts');
Route::get('/assistant/setup', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.assistant.setup', [], false, $request));
})->name('shopify.embedded.assistant.setup');
Route::get('/assistant/activity', function (Request $request, ShopifyEmbeddedUrlGenerator $urlGenerator) {
    return redirect()->to($urlGenerator->route('shopify.app.assistant.activity', [], false, $request));
})->name('shopify.embedded.assistant.activity');
Route::get('/go/{code}', [MarketingShortLinkRedirectController::class, 'show'])->name('marketing.short-links.redirect');
foreach ($evergrovePublicHosts as $host) {
    Route::domain($host)->get('/services/{service}', [EvergroveServicesController::class, 'service'])
        ->whereIn('service', [...array_keys(config('evergrove_site.cards')), 'pricing', 'tools']);
}
Route::get('/lander', [EvergroveServicesController::class, 'lander'])->name('evergrove.lander');
Route::get('/book', [EvergroveServicesController::class, 'book'])
    ->middleware(EnsureEvergroveProposalHost::class)
    ->name('evergrove.book');
Route::post('/book/brief', [EvergroveServicesController::class, 'submitBrief'])
    ->middleware([EnsureEvergroveProposalHost::class, 'throttle:6,1'])
    ->name('evergrove.book.brief');
Route::post('/book/hurdle', [EvergroveServicesController::class, 'submitHurdle'])
    ->middleware([EnsureEvergroveProposalHost::class, 'throttle:6,1'])
    ->name('evergrove.book.hurdle');
Route::get('/tools/project-estimate', [EvergroveServicesController::class, 'projectEstimate'])->name('evergrove.tools.project-estimate');
Route::get('/tools/ai-roi', [EvergroveServicesController::class, 'aiRoi'])->name('evergrove.tools.ai-roi');
Route::get('/tools/automation-savings', [EvergroveServicesController::class, 'automationSavings'])->name('evergrove.tools.automation-savings');
Route::post('/services/inquiries', [EvergroveServiceInquiryController::class, 'store'])->name('evergrove.inquiries.store');
Route::post('/platform/bud/conversations', [PublicBudConversationController::class, 'store'])
    ->middleware('throttle:20,1')
    ->block(30, 15)
    ->name('platform.bud.conversations');
Route::post('/platform/bud/conversations/finish', [PublicBudConversationController::class, 'finish'])
    ->middleware('throttle:20,1')
    ->block(30, 15)
    ->name('platform.bud.conversations.finish');
Route::match(['GET', 'POST'], '/platform/bud/transcripts/{inquiry}/confirm', [PublicBudConversationController::class, 'confirmEmail'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('platform.bud.transcripts.confirm');
Route::get('/platform/promo', [PlatformProductPagesController::class, 'promo'])->name('platform.promo');
Route::view('/story/field-notes-7c8b', 'platform.rickroll-story')->name('platform.story.rickroll');
Route::get('/platform/examples/{discipline?}', [PlatformProductPagesController::class, 'industryDemo'])
    ->where('discipline', 'retail|field|projects|studio|practice|community')
    ->name('platform.industry-demo');
Route::get('/platform/demos/green-shield-pest-control', [PlatformProductPagesController::class, 'pestControlFleetDemo'])
    ->name('platform.pest-control-fleet-demo');
Route::post('/platform/demos/green-shield-pest-control/login', [PlatformProductPagesController::class, 'pestControlFleetDemoLogin'])
    ->middleware('guest')
    ->name('platform.pest-control-fleet-demo.login');
Route::get('/platform/demos/green-shield-pest-control/login', fn () => redirect()->route('platform.pest-control-fleet-demo'))
    ->name('platform.pest-control-fleet-demo.login.redirect');
Route::get('/platform/demos/green-shield-pest-control/website', [PlatformProductPagesController::class, 'pestControlWebsite'])
    ->name('platform.pest-control-website');
Route::post('/platform/demos/green-shield-pest-control/website/reminders', [PlatformProductPagesController::class, 'submitPestControlReminder'])
    ->middleware('throttle:6,1')
    ->name('platform.pest-control-website.reminders');
Route::get('/platform/plans', [PlatformProductPagesController::class, 'plans'])->name('platform.plans');
Route::get('/platform/demo', [PlatformProductPagesController::class, 'demo'])->name('platform.demo');
Route::get('/platform/start', [PlatformProductPagesController::class, 'start'])->name('platform.start');
Route::get('/platform/signup', [\App\Http\Controllers\Onboarding\SelfServiceSignupController::class, 'show'])->name('self-service.signup');
Route::post('/platform/signup', [\App\Http\Controllers\Onboarding\SelfServiceSignupController::class, 'store'])->middleware('throttle:5,1,self-service-signup:')->name('self-service.signup.store');
Route::middleware(['auth', 'throttle:10,1,self-service-verification:'])->group(function (): void {
    Route::get('/platform/signup/check-email', [\App\Http\Controllers\Onboarding\SelfServiceSignupController::class, 'notice'])->name('self-service.verify.notice');
    Route::post('/platform/signup/verification-email', [\App\Http\Controllers\Onboarding\SelfServiceSignupController::class, 'resend'])->middleware('throttle:3,1,self-service-resend:')->name('self-service.verify.resend');
});
Route::get('/platform/signup/verify/{id}/{hash}', [\App\Http\Controllers\Onboarding\SelfServiceSignupController::class, 'verify'])
    ->middleware(['throttle:10,1,self-service-verification:', 'signed'])
    ->whereNumber('id')->name('self-service.verify');
Route::get('/platform/build', [\App\Http\Controllers\Onboarding\BranchSelectionController::class, 'show'])->name('platform.build');
Route::post('/platform/build', [\App\Http\Controllers\Onboarding\BranchSelectionController::class, 'save'])->middleware('throttle:30,1')->name('platform.build.save');
Route::post('/platform/build/branch', [\App\Http\Controllers\Onboarding\BranchSelectionController::class, 'add'])->middleware('throttle:30,1')->name('platform.build.add');
Route::get('/platform/request-access', [PlatformProductPagesController::class, 'requestAccess'])->name('platform.request-access');
Route::get('/platform/request-submitted', [PlatformProductPagesController::class, 'requestSubmitted'])->name('platform.request-submitted');
Route::get('/platform/contact', [PlatformProductPagesController::class, 'contact'])->name('platform.contact');
Route::post('/platform/access-request', [PlatformAccessRequestController::class, 'store'])->name('platform.access-request');
Route::get('/platform/catalog', [PlatformProductPagesController::class, 'catalogFeed'])->name('platform.catalog.feed');
Route::get('/explore/modules', [PlatformProductPagesController::class, 'moduleExplorer'])->name('platform.modules.explore');
Route::get('/explore/modules/{module}', [PlatformProductPagesController::class, 'moduleExplorer'])
    ->where('module', '[A-Za-z0-9_-]+')
    ->name('platform.modules.show');
Route::get('/.well-known/brand-discovery.json', [BrandDiscoveryController::class, 'wellKnown'])->name('discovery.well-known.brand');
Route::get('/api/public/discovery/brand/{tenant}', [BrandDiscoveryController::class, 'byTenant'])->name('discovery.public.brand');
Route::get('/api/public/discovery/structured/{tenant?}', [BrandDiscoveryController::class, 'structured'])->name('discovery.public.structured');
Route::get('/api/mobile/v1/modern-forestry/home', [ModernForestryProductCatalogController::class, 'home'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.home');
Route::get('/api/mobile/v1/modern-forestry/collections', [ModernForestryProductCatalogController::class, 'collections'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.collections');
Route::get('/api/mobile/v1/modern-forestry/collections/{handle}/products', [ModernForestryProductCatalogController::class, 'collectionProducts'])
    ->where('handle', '[A-Za-z0-9][A-Za-z0-9-]*')
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.collections.products');
Route::get('/api/mobile/v1/modern-forestry/products', ModernForestryProductCatalogController::class)
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.products');
Route::get('/api/mobile/v1/modern-forestry/products/{handle}', [ModernForestryProductCatalogController::class, 'show'])
    ->where('handle', '[A-Za-z0-9][A-Za-z0-9-]*')
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.products.show');
Route::post('/api/mobile/v1/modern-forestry/checkout', [ModernForestryProductCatalogController::class, 'checkout'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.checkout');
Route::post('/api/mobile/v1/modern-forestry/auth/session', [ModernForestryProductCatalogController::class, 'authSession'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.auth.session');
Route::get('/api/mobile/v1/modern-forestry/auth/config', [ModernForestryProductCatalogController::class, 'authConfig'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.auth.config');
Route::get('/api/mobile/v1/modern-forestry/auth/callback', [ModernForestryProductCatalogController::class, 'authCallback'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.auth.callback');
Route::post('/api/mobile/v1/modern-forestry/auth/token', [ModernForestryProductCatalogController::class, 'authToken'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.auth.token');
Route::post('/api/mobile/v1/modern-forestry/auth/refresh', [ModernForestryProductCatalogController::class, 'authRefresh'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.auth.refresh');
Route::post('/api/mobile/v1/modern-forestry/auth/review-demo', [ModernForestryProductCatalogController::class, 'authReviewDemo'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.auth.review-demo');
Route::get('/api/mobile/v1/modern-forestry/account', [ModernForestryProductCatalogController::class, 'account'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.account');
Route::get('/api/mobile/v1/modern-forestry/account/candle-club', [ModernForestryProductCatalogController::class, 'candleClub'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.account.candle-club');
Route::post('/api/mobile/v1/modern-forestry/account/candle-club/action', [ModernForestryProductCatalogController::class, 'candleClubAction'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.account.candle-club.action');
Route::post('/api/mobile/v1/modern-forestry/account/candle-club/monthly-scents/{monthlyScent}/feedback', [ModernForestryProductCatalogController::class, 'candleClubScentFeedback'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.account.candle-club.monthly-scents.feedback');
Route::post('/api/mobile/v1/modern-forestry/account/message', [ModernForestryProductCatalogController::class, 'accountMessage'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.account.message');
Route::post('/api/mobile/v1/modern-forestry/account/messages/read', [ModernForestryProductCatalogController::class, 'accountMessagesRead'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.account.messages.read');
Route::post('/api/mobile/v1/modern-forestry/account/profile-photo', [ModernForestryProductCatalogController::class, 'accountProfilePhoto'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:20,1')
    ->name('mobile.modern-forestry.account.profile-photo');
Route::post('/api/mobile/v1/modern-forestry/notifications/push/register', [ModernForestryProductCatalogController::class, 'registerPushDevice'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.notifications.push.register');
Route::get('/api/mobile/v1/modern-forestry/wishlist/status', [ModernForestryProductCatalogController::class, 'wishlistStatus'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.wishlist.status');
Route::post('/api/mobile/v1/modern-forestry/wishlist/add', [ModernForestryProductCatalogController::class, 'wishlistAdd'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.wishlist.add');
Route::post('/api/mobile/v1/modern-forestry/wishlist/remove', [ModernForestryProductCatalogController::class, 'wishlistRemove'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.wishlist.remove');
Route::get('/api/mobile/v1/modern-forestry/scents', [ModernForestryProductCatalogController::class, 'scents'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.scents');
Route::get('/api/mobile/v1/modern-forestry/scent-quiz', [ModernForestryProductCatalogController::class, 'scentQuiz'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.scent-quiz');
Route::post('/api/mobile/v1/modern-forestry/scent-quiz/results', [ModernForestryProductCatalogController::class, 'saveScentQuizResult'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.scent-quiz.results');
Route::get('/api/mobile/v1/modern-forestry/social-share/config', [ModernForestryProductCatalogController::class, 'socialShareConfig'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.social-share.config');
Route::post('/api/mobile/v1/modern-forestry/social-share/started', [ModernForestryProductCatalogController::class, 'socialShareStarted'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.social-share.started');
Route::post('/api/mobile/v1/modern-forestry/social-share/claim', [ModernForestryProductCatalogController::class, 'socialShareClaim'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.social-share.claim');
Route::get('/api/mobile/v1/modern-forestry/rewards', [ModernForestryProductCatalogController::class, 'rewards'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.rewards');
Route::post('/api/mobile/v1/modern-forestry/rewards/verified-account', [ModernForestryProductCatalogController::class, 'createVerifiedRewardAccount'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:10,1')
    ->name('mobile.modern-forestry.rewards.verified-account');
Route::post('/api/mobile/v1/modern-forestry/rewards/existing-wallet-review', [ModernForestryProductCatalogController::class, 'requestExistingWalletReview'])
    ->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:10,1')->name('mobile.modern-forestry.rewards.wallet-review.request');
Route::get('/api/mobile/v1/modern-forestry/rewards/existing-wallet-review-terms', [ModernForestryProductCatalogController::class, 'existingWalletReviewTerms'])
    ->middleware('throttle:30,1')->name('mobile.modern-forestry.rewards.wallet-review.terms');
Route::get('/api/mobile/v1/modern-forestry/rewards/existing-wallet-review/{reference}', [ModernForestryProductCatalogController::class, 'existingWalletReviewStatus'])
    ->where('reference', '[a-f0-9]{32}')->middleware('throttle:30,1')->name('mobile.modern-forestry.rewards.wallet-review.status');
Route::post('/api/mobile/v1/modern-forestry/rewards/pos-authorization', [ModernForestryProductCatalogController::class, 'issuePosRewardAuthorization'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.rewards.pos-authorization');
Route::post('/api/mobile/v1/modern-forestry/rewards/redeem', [ModernForestryProductCatalogController::class, 'redeemReward'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.rewards.redeem');
Route::post('/api/mobile/v1/modern-forestry/rewards/release', [ModernForestryProductCatalogController::class, 'releaseReward'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.rewards.release');
Route::post('/api/mobile/v1/modern-forestry/bag/sync', [ModernForestryProductCatalogController::class, 'syncBag'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.bag.sync');
Route::get('/api/mobile/v1/modern-forestry/product-reviews/status', [ModernForestryProductCatalogController::class, 'productReviewStatus'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.product-reviews.status');
Route::post('/api/mobile/v1/modern-forestry/product-reviews/submit', [ModernForestryProductCatalogController::class, 'submitProductReview'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:30,1')
    ->name('mobile.modern-forestry.product-reviews.submit');
Route::get('/api/mobile/v1/modern-forestry/session-status', [ModernForestryProductCatalogController::class, 'sessionStatus'])
    ->middleware('throttle:60,1')
    ->name('mobile.modern-forestry.session-status');
Route::get('/mobile/authorize', \App\Http\Controllers\Mobile\EverbranchMobileAuthorizationController::class)
    ->middleware('throttle:20,1')
    ->name('mobile.everbranch.authorize');
Route::get('/email/confirm/{id}/{hash}', ConfirmEmailController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->whereNumber('id')
    ->name('verification.confirm');
Route::get('/sitemaps/discovery.xml', [BrandDiscoveryController::class, 'sitemap'])->name('discovery.sitemap');
Route::get('/workspace-brand-assets/{profile}/{slot}', [TenantBrandController::class, 'asset'])
    ->whereNumber('profile')
    ->whereIn('slot', ['light_logo', 'dark_logo', 'icon'])
    ->name('tenant.brand.assets.show');

Route::post('/website/forms/{page}', [ManagedWebsiteController::class, 'submitForm'])
    ->middleware('throttle:6,1,store-contact:')
    ->name('managed-website.forms.submit');

Route::get('/website-catalog-media/{media}', [\App\Http\Controllers\WebsiteCatalogController::class, 'media'])->name('managed-website.catalog.media');

Route::get('/website-media/{media}', [ManagedWebsiteController::class, 'showMedia'])
    ->name('managed-website.media.show');
Route::get('/website-thumbnail-source/{siteVersion}/{pageVersion}', [ManagedWebsiteController::class, 'thumbnailSource'])
    ->middleware('signed')
    ->name('managed-website.thumbnail.source');

// Native Website Commerce routes are host-resolved inside the controller. They
// intentionally do not share any Shopify or legacy Order route/model.
Route::get('/shop', [WebsiteCommerceController::class, 'shop'])->name('managed-website.store.index');
Route::get('/products/{handle}', [WebsiteCommerceController::class, 'showProduct'])->name('managed-website.store.products.show');
Route::post('/products/{handle}/quote', [WebsiteCommerceController::class, 'requestQuote'])->middleware('throttle:6,1,store-quote:')->name('managed-website.store.products.quote');
Route::get('/cart', [WebsiteCommerceController::class, 'cart'])->name('managed-website.store.cart');
require __DIR__.'/store-reviews.php';
require __DIR__.'/store-wishlist.php';
Route::get('/account', [WebsiteShopperAccountController::class, 'index'])->name('managed-website.store.account');
Route::post('/account/link', [WebsiteShopperAccountController::class, 'requestLink'])->middleware('throttle:5,1,store-account-link:')->name('managed-website.store.account.link');
Route::get('/account/verify/{token}', [WebsiteShopperAccountController::class, 'verify'])->middleware('throttle:20,1,store-account-verify:')->name('managed-website.store.account.verify');
Route::post('/account/verify/{token}', [WebsiteShopperAccountController::class, 'consume'])->middleware('throttle:20,1,store-account-verify:')->name('managed-website.store.account.consume');
Route::post('/account/logout', [WebsiteShopperAccountController::class, 'logout'])->name('managed-website.store.account.logout');
Route::post('/account/profile', [WebsiteShopperAccountController::class, 'updateProfile'])->middleware('throttle:20,1,store-account-profile:')->name('managed-website.store.account.profile');
Route::get('/account/orders/{number}', [WebsiteShopperAccountController::class, 'order'])->name('managed-website.store.account.orders.show');
Route::post('/cart/items/{variant}', [WebsiteCommerceController::class, 'addCartItem'])->middleware('throttle:30,1,store-cart:')->name('managed-website.store.cart.items.store');
Route::post('/cart/lines/{item}', [WebsiteCommerceController::class, 'updateCartItem'])->middleware('throttle:30,1,store-cart:')->name('managed-website.store.cart.lines.update');
Route::post('/checkout/website/resume', [WebsiteCommerceController::class, 'resumeCheckout'])->middleware('throttle:10,1,store-checkout:')->name('managed-website.store.checkout.resume');
Route::post('/checkout/website/cancel', [WebsiteCommerceController::class, 'cancelCheckout'])->middleware('throttle:10,1,store-checkout:')->name('managed-website.store.checkout.cancel');
Route::post('/checkout/website', [WebsiteCommerceController::class, 'checkout'])->middleware('throttle:10,1,store-checkout:')->name('managed-website.store.checkout');
Route::get('/checkout/website/shop-pay/{uuid}', [\App\Http\Controllers\WebsiteShopPayController::class, 'show'])->whereUuid('uuid')->middleware('throttle:60,1,store-wallet-view:')->name('managed-website.store.shop-pay');
Route::post('/checkout/website/shop-pay/{uuid}', [\App\Http\Controllers\WebsiteShopPayController::class, 'event'])->whereUuid('uuid')->middleware('throttle:30,1,store-wallet:')->name('managed-website.store.shop-pay.event');
Route::post('/webhooks/website-shop-pay', [\App\Http\Controllers\WebsiteShopPayController::class, 'webhook'])->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:120,1,store-wallet-events:')->name('managed-website.store.shop-pay.webhook');
Route::post('/cart/shipping-rates', [WebsiteCommerceController::class, 'shippingRates'])->middleware('throttle:10,1,store-shipping-quotes:')->name('managed-website.store.shipping-rates');
Route::get('/checkout/website/success', [WebsiteCommerceController::class, 'success'])->name('managed-website.store.success');
Route::domain(config('tenancy.domains.canonical.landlord_host'))->prefix('connected-website/carolina-barrel/invoices')
    ->middleware(\App\Http\Middleware\ProtectConnectedInvoiceResponse::class)
    ->name('website-invoices.connected.')->where(['token' => '[A-Za-z0-9]{56}'])->group(function (): void {
        Route::get('/{token}', [\App\Http\Controllers\WebsiteInvoicePaymentController::class, 'show'])->middleware('throttle:60,1')->name('show');
        Route::post('/{token}/accept', [\App\Http\Controllers\WebsiteInvoicePaymentController::class, 'accept'])->middleware('throttle:10,1')->name('accept');
        Route::post('/{token}/pay', [\App\Http\Controllers\WebsiteInvoicePaymentController::class, 'pay'])->middleware('throttle:10,1')->name('pay');
        Route::post('/{token}/refresh', [\App\Http\Controllers\WebsiteInvoicePaymentController::class, 'refresh'])->middleware('throttle:10,1')->name('refresh');
    });
Route::get('/invoices/{token}', [\App\Http\Controllers\WebsiteInvoicePaymentController::class, 'show'])->middleware('throttle:60,1')->name('website-invoices.public.show');
Route::post('/invoices/{token}/accept', [\App\Http\Controllers\WebsiteInvoicePaymentController::class, 'accept'])->middleware('throttle:10,1')->name('website-invoices.public.accept');
Route::post('/invoices/{token}/pay', [\App\Http\Controllers\WebsiteInvoicePaymentController::class, 'pay'])->middleware('throttle:10,1')->name('website-invoices.public.pay');
Route::post('/invoices/{token}/refresh', [\App\Http\Controllers\WebsiteInvoicePaymentController::class, 'refresh'])->middleware('throttle:10,1')->name('website-invoices.public.refresh');
Route::get('/orders/track', [\App\Http\Controllers\WebsiteOrderTrackingController::class, 'show'])->middleware('throttle:60,1')->name('managed-website.store.tracking');
Route::post('/webhooks/website-stripe', [WebsiteCommerceController::class, 'webhook'])->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:120,1,store-stripe-events:')->name('managed-website.store.webhook');
Route::post('/webhooks/website-easypost', [WebsiteCommerceController::class, 'shippingWebhook'])->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:120,1,store-carrier-events:')->name('managed-website.store.shipping-webhook');
Route::post('/webhooks/subscriptions/{publicId}', \App\Http\Controllers\SubscriptionProviderWebhookController::class)
    ->whereUuid('publicId')->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:120,1')
    ->name('subscriptions.provider.webhook');
Route::post('/webhooks/bouncie', [FleetTrackingWebhookController::class, 'bouncie'])->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:120,1')->name('fleet-tracking.webhooks.bouncie');

Route::prefix('signup/classes/{tenant:slug}')
    ->name('public.classes.')
    ->middleware('throttle:60,1,class-pages:')
    ->group(function (): void {
        Route::get('/', [PublicClassSignupController::class, 'index'])->name('index');
        Route::get('/{class}', [PublicClassSignupController::class, 'show'])->name('show');
        Route::post('/{class}', [PublicClassSignupController::class, 'store'])
            ->middleware('throttle:10,1,class-signup:')
            ->name('store');
    });

Route::get('/subscriptions/manage/{token}', [\App\Http\Controllers\SubscriptionPilotCustomerController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:60,1')->name('subscriptions.pilot.customer');
Route::get('/subscriptions/member/{token}', [\App\Http\Controllers\SubscriptionReplacementCustomerController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:60,1')->name('subscriptions.replacement.customer');
Route::post('/subscriptions/member/{token}', [\App\Http\Controllers\SubscriptionReplacementCustomerController::class, 'change'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('subscriptions.replacement.customer.change');
Route::post('/subscriptions/member/{token}/delivery/review', [\App\Http\Controllers\SubscriptionReplacementCustomerController::class, 'reviewDelivery'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:6,1')->name('subscriptions.replacement.customer.delivery.review');
Route::post('/subscriptions/member/{token}/delivery/confirm', [\App\Http\Controllers\SubscriptionReplacementCustomerController::class, 'confirmDelivery'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:6,1')->name('subscriptions.replacement.customer.delivery.confirm');
Route::get('/subscriptions/member/{token}/delivery/{requestId}', [\App\Http\Controllers\SubscriptionReplacementCustomerController::class, 'deliveryStatus'])
    ->where('token', '[A-Za-z0-9]{64}')->whereUuid('requestId')->middleware('throttle:30,1')->name('subscriptions.replacement.customer.delivery.status');
Route::post('/subscriptions/member/{token}/delivery/{requestId}/discard', [\App\Http\Controllers\SubscriptionReplacementCustomerController::class, 'discardDelivery'])
    ->where('token', '[A-Za-z0-9]{64}')->whereUuid('requestId')->middleware('throttle:6,1')->name('subscriptions.replacement.customer.delivery.discard');
Route::get('/subscriptions/member/{token}/payments/{cycleId}', [\App\Http\Controllers\SubscriptionReplacementCustomerController::class, 'paymentStatus'])
    ->where('token', '[A-Za-z0-9]{64}')->whereUuid('cycleId')->middleware('throttle:12,1')->name('subscriptions.replacement.customer.payment.status');
Route::post('/subscriptions/member/{token}/payments/{cycleId}/verify', [\App\Http\Controllers\SubscriptionReplacementCustomerController::class, 'verifyPayment'])
    ->where('token', '[A-Za-z0-9]{64}')->whereUuid('cycleId')->middleware('throttle:6,1')->name('subscriptions.replacement.customer.payment.verify');
Route::post('/api/mobile/v1/modern-forestry/account/subscriptions/manage', [\App\Http\Controllers\SubscriptionPilotCustomerController::class, 'mobileManage'])
    ->withoutMiddleware([VerifyCsrfToken::class])->middleware('throttle:10,1')->name('subscriptions.pilot.mobile-manage');
Route::post('/subscriptions/manage/{token}/authorize', [\App\Http\Controllers\SubscriptionPilotCustomerController::class, 'authorizePayment'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:6,1')->name('subscriptions.pilot.customer.authorize');
Route::post('/subscriptions/manage/{token}/stop', [\App\Http\Controllers\SubscriptionPilotCustomerController::class, 'stop'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:10,1')->name('subscriptions.pilot.customer.stop');
Route::post('/subscriptions/manage/{token}/payments/{cycle}/authenticate', [\App\Http\Controllers\SubscriptionPilotCustomerController::class, 'authentication'])
    ->where('token', '[A-Za-z0-9]{64}')->whereNumber('cycle')->middleware('throttle:6,1')->name('subscriptions.pilot.customer.authentication');
Route::post('/subscriptions/manage/{token}/payments/{cycle}/confirm', [\App\Http\Controllers\SubscriptionPilotCustomerController::class, 'confirmPayment'])
    ->where('token', '[A-Za-z0-9]{64}')->whereNumber('cycle')->middleware('throttle:10,1')->name('subscriptions.pilot.customer.confirm');
Route::post('/webhooks/subscriptions/stripe', [\App\Http\Controllers\SubscriptionPilotWebhookController::class, 'receive'])
    ->withoutMiddleware([VerifyCsrfToken::class])->name('subscriptions.pilot.stripe-webhook');

Route::middleware(['auth', 'verified'])->group(function () {

    Route::middleware(['tenant.access', 'module:subscriptions'])
        ->get('/subscriptions/pilot', [\App\Http\Controllers\SubscriptionPilotController::class, 'index'])
        ->name('subscriptions.pilot.index');
    Route::middleware(['tenant.access', 'module:subscriptions', 'throttle:6,1'])
        ->post('/subscriptions/pilot/{member}/refresh-orders', [\App\Http\Controllers\SubscriptionPilotController::class, 'refresh'])
        ->whereNumber('member')->name('subscriptions.pilot.refresh-orders');
    Route::middleware(['tenant.access', 'module:subscriptions'])->prefix('subscriptions/pilot')->name('subscriptions.pilot.')->group(function (): void {
        Route::post('/recharge-connect', [\App\Http\Controllers\SubscriptionPilotEnrollmentController::class, 'connectRecharge'])->middleware('throttle:6,1')->name('recharge-connect');
        Route::get('/{member}/enrollment', [\App\Http\Controllers\SubscriptionPilotEnrollmentController::class, 'review'])->whereNumber('member')->name('enrollment.review');
        Route::post('/{member}/enrollment/quote', [\App\Http\Controllers\SubscriptionPilotEnrollmentController::class, 'quote'])->whereNumber('member')->middleware('throttle:10,1')->name('enrollment.quote');
        Route::post('/{member}/enrollment/prepare', [\App\Http\Controllers\SubscriptionPilotEnrollmentController::class, 'prepare'])->whereNumber('member')->middleware('throttle:10,1')->name('enrollment.prepare');
        Route::post('/{member}/enrollment/access', [\App\Http\Controllers\SubscriptionPilotEnrollmentController::class, 'access'])->whereNumber('member')->middleware('throttle:6,1')->name('enrollment.access');
        Route::post('/{member}/enrollment/activate', [\App\Http\Controllers\SubscriptionPilotEnrollmentController::class, 'activate'])->whereNumber('member')->middleware('throttle:6,1')->name('enrollment.activate');
    });

    Route::middleware(['tenant.access', 'module:subscriptions'])
        ->get('/subscriptions', [\App\Http\Controllers\SubscriptionWorkspaceController::class, 'index'])
        ->name('subscriptions.workspace.index');

    Route::middleware(['tenant.access', 'module:subscriptions'])->prefix('subscriptions/recharge')->name('subscriptions.recharge.')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\SubscriptionRechargeController::class, 'index'])->name('index');
        Route::get('/records/{resource}', [\App\Http\Controllers\SubscriptionRechargeController::class, 'show'])->whereNumber('resource')->name('show');
        Route::get('/settings/{category}', [\App\Http\Controllers\SubscriptionRechargeController::class, 'settings'])->whereIn('category', array_keys(\App\Services\Subscriptions\SubscriptionRechargeManualSettingsService::SOURCE_PATHS))->name('settings');
        Route::post('/source', [\App\Http\Controllers\SubscriptionRechargeController::class, 'source'])->middleware('throttle:10,1')->name('source');
        Route::post('/verify', [\App\Http\Controllers\SubscriptionRechargeController::class, 'verify'])->middleware('throttle:10,1')->name('verify');
        Route::post('/capture', [\App\Http\Controllers\SubscriptionRechargeController::class, 'capture'])->middleware('throttle:20,1')->name('capture');
        Route::post('/prepare', [\App\Http\Controllers\SubscriptionRechargeController::class, 'prepare'])->middleware('throttle:20,1')->name('prepare');
    });

    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->get('/sales-channels', [SalesChannelController::class, 'index'])
        ->name('sales-channels.index');

    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access', \App\Http\Middleware\EnsureManagedWebsiteEditorMembership::class, 'module:managed_website', \App\Http\Middleware\UseConnectedWebsiteEditor::class])
        ->prefix('website')
        ->name('managed-website.')
        ->group(function (): void {
            Route::get('/', [ManagedWebsiteController::class, 'index'])->name('index');
            Route::get('/connected', [\App\Http\Controllers\ConnectedWebsiteController::class, 'index'])->name('connected.index');
            Route::post('/connected/theme', [\App\Http\Controllers\ConnectedWebsiteController::class, 'applyTheme'])->name('connected.theme');
            Route::post('/connected/draft', [\App\Http\Controllers\ConnectedWebsiteController::class, 'save'])->name('connected.save');
            Route::post('/connected/publish', [\App\Http\Controllers\ConnectedWebsiteController::class, 'publish'])->name('connected.publish');
            Route::post('/connected/restore', [\App\Http\Controllers\ConnectedWebsiteController::class, 'restore'])->name('connected.restore');
            Route::post('/', [ManagedWebsiteController::class, 'create'])->name('create');
            Route::post('/setup', [ManagedWebsiteController::class, 'saveSetup'])->name('setup.save');
            Route::post('/store-launch', \App\Http\Controllers\StoreLaunchController::class)->middleware('throttle:20,1')->name('store-launch');
            Route::get('/store-reviews', [\App\Http\Controllers\WebsiteProductReviewController::class, 'index'])->name('store-reviews.index');
            Route::post('/store-reviews/{review}', [\App\Http\Controllers\WebsiteProductReviewController::class, 'moderate'])
                ->whereNumber('review')->middleware('throttle:30,1')->name('store-reviews.moderate');
            Route::post('/mobile-previewed', [ManagedWebsiteController::class, 'markMobilePreviewed'])->name('mobile-previewed');
            Route::get('/leads', [ManagedWebsiteController::class, 'leads'])->name('leads.index');
            Route::get('/services', [WebsiteCommerceController::class, 'services'])->name('services.index');
            Route::get('/preview/shop', [\App\Http\Controllers\WebsiteStorePreviewController::class, 'shop'])->name('preview.shop');
            Route::get('/preview/products/{product}', [\App\Http\Controllers\WebsiteStorePreviewController::class, 'product'])->whereNumber('product')->name('preview.product');
            Route::post('/services', [WebsiteCommerceController::class, 'storeService'])->name('services.store');
            Route::put('/services/{product}', [WebsiteCommerceController::class, 'updateService'])->name('services.update');
            Route::post('/themes', [ManagedWebsiteController::class, 'applyTheme'])->name('themes.apply');
            Route::post('/domains', [ManagedWebsiteController::class, 'requestDomain'])->name('domains.request');
            Route::get('/domains/availability', [\App\Http\Controllers\WebsiteAddressController::class, 'availability'])->middleware('throttle:90,1,website-address:')->name('domains.availability');
            Route::post('/domains/rename', [\App\Http\Controllers\WebsiteAddressController::class, 'rename'])->middleware('throttle:12,1,website-rename:')->name('domains.rename');
            Route::post('/domains/primary', [\App\Http\Controllers\WebsiteAddressController::class, 'primary'])->name('domains.primary');
            Route::post('/domains/{domain}/move', [\App\Http\Controllers\WebsiteAddressController::class, 'move'])->whereNumber('domain')->middleware('throttle:12,1,website-move:')->name('domains.move');
            Route::post('/domains/{domain}/verify', [ManagedWebsiteController::class, 'verifyDomain'])->name('domains.verify');
            Route::get('/domains/{domain}/status', [ManagedWebsiteController::class, 'domainStatus'])->middleware('throttle:60,1,website-domain-status:')->name('domains.status');
            Route::post('/domains/{domain}/activate', [ManagedWebsiteController::class, 'activateDomain'])->name('domains.activate');
            Route::post('/domains/{domain}/deactivate', [ManagedWebsiteController::class, 'deactivateDomain'])->name('domains.deactivate');
            Route::post('/domains/{domain}/cancel', [ManagedWebsiteController::class, 'cancelDomain'])->name('domains.cancel');
            Route::put('/editor/theme', [ManagedWebsiteController::class, 'saveTheme'])->name('editor.theme.save');
            Route::get('/editor/{page}', [ManagedWebsiteController::class, 'editor'])->name('editor');
            Route::put('/editor/{page}', [ManagedWebsiteController::class, 'saveEditor'])->name('editor.save');
            Route::get('/editor/{page}/preview', [ManagedWebsiteController::class, 'preview'])->name('editor.preview');
            Route::get('/editor/{page}/preview-site', [ManagedWebsiteController::class, 'previewSite'])->name('editor.preview.site');
            Route::get('/editor/{page}/history', [\App\Http\Controllers\ManagedWebsiteHistoryController::class, 'index'])->name('history.index');
            Route::post('/editor/{page}/history/{version}/restore', [\App\Http\Controllers\ManagedWebsiteHistoryController::class, 'restorePage'])->whereNumber('version')->name('history.page.restore');
            Route::post('/history/site/{version}/restore', [\App\Http\Controllers\ManagedWebsiteHistoryController::class, 'restoreSite'])->whereNumber('version')->name('history.site.restore');
            Route::post('/editor/publish', [ManagedWebsiteController::class, 'publishEditor'])->name('editor.publish');
            Route::get('/media', [ManagedWebsiteController::class, 'media'])->name('media.index');
            Route::post('/media', [ManagedWebsiteController::class, 'storeMedia'])->name('media.store');
            Route::get('/thumbnails/{siteVersion}', [ManagedWebsiteController::class, 'showThumbnail'])->name('thumbnails.show');
            require __DIR__.'/store-catalog.php';
            require __DIR__.'/store-themes.php';
            require __DIR__.'/store-inbox.php';
            Route::get('/products', [\App\Http\Controllers\WebsiteCatalogController::class, 'index'])->name('products.index');
            Route::get('/products/create', [\App\Http\Controllers\WebsiteCatalogController::class, 'create'])->name('products.create');
            Route::get('/products/{product}/edit', [\App\Http\Controllers\WebsiteCatalogController::class, 'edit'])->name('products.edit');
            Route::get('/collections', [\App\Http\Controllers\WebsiteCatalogController::class, 'collections'])->name('collections.index');
            Route::get('/collections/create', [\App\Http\Controllers\WebsiteCatalogController::class, 'createCollection'])->name('collections.create');
            Route::post('/collections', [\App\Http\Controllers\WebsiteCatalogController::class, 'storeCollection'])->name('collections.store');
            Route::get('/collections/{collection}/edit', [\App\Http\Controllers\WebsiteCatalogController::class, 'editCollection'])->name('collections.edit');
            Route::put('/collections/{collection}', [\App\Http\Controllers\WebsiteCatalogController::class, 'updateCollection'])->name('collections.update');
            Route::get('/commerce/imports', [WebsiteCommerceController::class, 'imports'])->name('commerce.imports');
            Route::post('/commerce/imports/dry-run', [WebsiteCommerceController::class, 'createImportDryRun'])->name('commerce.imports.dry-run');
            Route::get('/commerce/shipping', [WebsiteCommerceController::class, 'shippingSettings'])->name('commerce.shipping');
            Route::get('/commerce/freight', [\App\Http\Controllers\WebsiteFreightSetupController::class, 'show'])->name('commerce.freight');
            Route::post('/commerce/freight', [\App\Http\Controllers\WebsiteFreightSetupController::class, 'store'])->middleware('throttle:10,1')->name('commerce.freight.store');
            Route::post('/commerce/shipping/connection', [\App\Http\Controllers\WebsiteCarrierSetupController::class, 'store'])->name('commerce.shipping.connection.store');
            Route::post('/commerce/shipping/verify-rates', [\App\Http\Controllers\WebsiteCarrierSetupController::class, 'verifyRates'])
                ->middleware('throttle:10,1,store-shipping-quotes:')->name('commerce.shipping.verify-rates');
            Route::get('/commerce/printing', [\App\Http\Controllers\WebsiteLabelController::class, 'settings'])->name('printing.settings');
            Route::post('/commerce/printing/profiles', [\App\Http\Controllers\WebsiteLabelController::class, 'saveProfile'])->name('printing.profiles.save');
            Route::get('/commerce/printing/test.pdf', [\App\Http\Controllers\WebsiteLabelController::class, 'testDocument'])->name('printing.test');
            Route::get('/commerce/pirate-ship', [PirateShipBridgeController::class, 'index'])->name('commerce.pirate-ship');
            Route::get('/commerce/pirate-ship/orders.csv', [PirateShipBridgeController::class, 'export'])->name('commerce.pirate-ship.export');
            Route::post('/commerce/pirate-ship/tracking', [PirateShipBridgeController::class, 'import'])->name('commerce.pirate-ship.import');
            Route::post('/commerce/shipping/locations', [WebsiteCommerceController::class, 'saveFulfillmentLocation'])->name('commerce.shipping.locations.store');
            Route::post('/commerce/shipping/packages', [WebsiteCommerceController::class, 'saveShippingPackage'])->name('commerce.shipping.packages.store');
            Route::post('/commerce/shipping/policy', [WebsiteCommerceController::class, 'saveShippingPolicy'])->name('commerce.shipping.policy.store');
            Route::post('/commerce/shipping/presets/{kind}/{preset}', [WebsiteCommerceController::class, 'shippingPresetStatus'])->whereIn('kind', ['packages', 'locations'])->whereNumber('preset')->name('commerce.shipping.presets.status');
            Route::get('/products/export', [WebsiteCommerceController::class, 'exportProducts'])->name('products.export');
            Route::post('/products/import', [WebsiteCommerceController::class, 'importProducts'])->name('products.import');
            Route::get('/products/shipping-weights', [\App\Http\Controllers\WebsiteCatalogController::class, 'shippingWeights'])->name('products.shipping-weights');
            Route::post('/products/shipping-weights', [\App\Http\Controllers\WebsiteCatalogController::class, 'saveShippingWeights'])->name('products.shipping-weights.save');
            Route::post('/products', [\App\Http\Controllers\WebsiteCatalogController::class, 'store'])->name('products.store');
            Route::put('/products/{product}', [\App\Http\Controllers\WebsiteCatalogController::class, 'update'])->name('products.update');
            Route::delete('/products/{product}', [\App\Http\Controllers\WebsiteCatalogController::class, 'archive'])->name('products.destroy');
            Route::get('/customers', [WebsiteCommerceController::class, 'customers'])->name('customers.index');
            Route::get('/customers/create', [WebsiteCommerceController::class, 'createCustomer'])->name('customers.create');
            Route::post('/customers', [WebsiteCommerceController::class, 'storeCustomer'])->name('customers.store');
            Route::get('/customers/{customer}', [WebsiteCommerceController::class, 'showCustomer'])->name('customers.show');
            Route::put('/customers/{customer}', [WebsiteCommerceController::class, 'updateCustomer'])->name('customers.update');
            Route::get('/orders', [WebsiteCommerceController::class, 'orders'])->name('orders.index');
            Route::get('/orders/quotes', [\App\Http\Controllers\WebsiteQuoteController::class, 'index'])->name('quotes.index');
            Route::post('/orders/quotes/{submission}/reply', [\App\Http\Controllers\WebsiteQuoteController::class, 'reply'])->name('quotes.reply');
            Route::get('/orders/create', [WebsiteCommerceController::class, 'createOrder'])->name('orders.create');
            Route::post('/orders/drafts', [WebsiteCommerceController::class, 'storeDraftOrder'])->name('orders.drafts.store');
            Route::get('/orders/{order}', [WebsiteCommerceController::class, 'showOrder'])->name('orders.show');
            Route::get('/orders/{order}/print', [WebsiteCommerceController::class, 'printOrder'])->name('orders.print');
            Route::get('/orders/{order}/freight', [\App\Http\Controllers\WebsiteFreightController::class, 'show'])->name('orders.freight');
            Route::post('/orders/{order}/freight', [\App\Http\Controllers\WebsiteFreightController::class, 'save'])->name('orders.freight.save');
            Route::post('/orders/{order}/freight/account', [\App\Http\Controllers\WebsiteFreightController::class, 'connect'])->name('orders.freight.account');
            Route::post('/orders/{order}/freight/quotes', [\App\Http\Controllers\WebsiteFreightController::class, 'quote'])->name('orders.freight.quotes');
            Route::post('/orders/{order}/freight/book', [\App\Http\Controllers\WebsiteFreightController::class, 'book'])->name('orders.freight.book');
            Route::post('/orders/{order}/freight/check', [\App\Http\Controllers\WebsiteFreightController::class, 'check'])->name('orders.freight.check');
            Route::post('/orders/{order}/freight/cancel', [\App\Http\Controllers\WebsiteFreightController::class, 'cancel'])->name('orders.freight.cancel');
            Route::post('/orders/{order}/freight/handoff', [\App\Http\Controllers\WebsiteFreightController::class, 'handoff'])->name('orders.freight.handoff');
            Route::get('/orders/{order}/freight/documents/{index}', [\App\Http\Controllers\WebsiteFreightController::class, 'document'])->whereNumber('index')->name('orders.freight.document');
            Route::post('/orders/{order}/fulfill', [WebsiteCommerceController::class, 'fulfill'])->name('orders.fulfill');
            Route::post('/orders/{order}/cancel', [WebsiteCommerceController::class, 'cancel'])->name('orders.cancel');
            Route::post('/orders/{order}/refund', [WebsiteCommerceController::class, 'refund'])->name('orders.refund');
            Route::post('/orders/{order}/refunds/check', [WebsiteCommerceController::class, 'checkRefunds'])->name('orders.refunds.check');
            Route::post('/orders/{order}/notifications/{notificationId}/retry', [\App\Http\Controllers\WebsiteOrderNotificationController::class, 'retry'])->whereNumber('notificationId')->name('notifications.retry');
            Route::post('/orders/{order}/notifications/{notificationId}/resolve', [\App\Http\Controllers\WebsiteOrderNotificationController::class, 'resolve'])->whereNumber('notificationId')->name('notifications.resolve');
            Route::post('/orders/{order}/notes', [WebsiteCommerceController::class, 'addOrderNote'])->name('orders.notes.store');
            Route::post('/orders/{order}/labels', [WebsiteCommerceController::class, 'purchaseLabel'])->name('orders.labels.purchase');
            Route::post('/shipments/{shipment}/void', [WebsiteCommerceController::class, 'voidLabel'])->name('shipments.void');
            Route::post('/shipments/{shipment}/check', [WebsiteCommerceController::class, 'reconcileShipment'])->name('shipments.check');
            Route::post('/shipments/{shipment}/resume', [WebsiteCommerceController::class, 'resumePostage'])->name('shipments.resume');
            Route::post('/shipments/{shipment}/pack', [WebsiteCommerceController::class, 'packShipment'])->name('shipments.pack');
            Route::post('/shipments/{shipment}/handoff', [WebsiteCommerceController::class, 'handoffShipment'])->name('shipments.handoff');
            Route::post('/shipments/{shipment}/replacement', [WebsiteCommerceController::class, 'prepareReplacement'])->name('shipments.replacement');
            Route::post('/shipments/{shipment}/replacement/approve', [WebsiteCommerceController::class, 'approveReplacement'])->name('shipments.replacement.approve');
            Route::get('/shipments/{shipment}/label', [\App\Http\Controllers\WebsiteLabelController::class, 'show'])->name('labels.show');
            Route::post('/shipments/{shipment}/label/prepare', [\App\Http\Controllers\WebsiteLabelController::class, 'prepare'])->name('labels.prepare');
            Route::get('/shipments/{shipment}/label.pdf', [\App\Http\Controllers\WebsiteLabelController::class, 'download'])->name('labels.download');
            Route::post('/shipments/{shipment}/prints', [\App\Http\Controllers\WebsiteLabelController::class, 'requestPrint'])->name('labels.print');
            Route::get('/shipments/{shipment}/prints/{requestId}', [\App\Http\Controllers\WebsiteLabelController::class, 'printView'])->name('labels.print-view');
            Route::get('/shipments/{shipment}/prints/{requestId}/image', [\App\Http\Controllers\WebsiteLabelController::class, 'image'])->name('labels.image');
            Route::post('/shipments/{shipment}/prints/{requestId}/result', [\App\Http\Controllers\WebsiteLabelController::class, 'printResult'])->name('labels.print-result');
            Route::post('/pages', [ManagedWebsiteController::class, 'storePage'])->name('pages.store');
            Route::delete('/pages/{page}', [ManagedWebsiteController::class, 'destroyPage'])->name('pages.destroy');
            Route::put('/pages/{page}', [ManagedWebsiteController::class, 'savePage'])->name('pages.update');
            Route::post('/publish', [ManagedWebsiteController::class, 'publish'])->name('publish');
            Route::post('/pages/{page}/versions/{version}/rollback', [ManagedWebsiteController::class, 'rollback'])->name('pages.rollback');
        });

    Route::middleware(['tenant.access', 'role:admin'])->prefix('workspace/brand')->name('tenant.brand.')->group(function (): void {
        Route::get('/', [TenantBrandController::class, 'edit'])->name('edit');
        Route::put('/', [TenantBrandController::class, 'update'])->name('update');
        Route::post('/assets/{slot}', [TenantBrandController::class, 'upload'])->name('assets.upload');
        Route::post('/reset', [TenantBrandController::class, 'reset'])->name('reset');
        Route::get('/kit/{asset}', [TenantBrandController::class, 'downloadKit'])->name('kit.download');
    });

    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])->prefix('agreements')->name('agreements.')->group(function (): void {
        Route::get('/', [TenantAgreementController::class, 'index'])->name('index');
        Route::get('/{agreement}', [TenantAgreementController::class, 'show'])->name('show');
        Route::get('/{agreement}/download', [TenantAgreementController::class, 'download'])->name('download');
    });

    Route::get('/workspace/create', [FirstLoginWorkspaceController::class, 'show'])
        ->name('workspace.first-login');
    Route::put('/workspace/create/draft', [FirstLoginWorkspaceController::class, 'saveDraft'])->middleware('throttle:30,1')->name('workspace.first-login.draft');
    Route::post('/workspace/create', [FirstLoginWorkspaceController::class, 'store'])
        ->name('workspace.first-login.store');
    Route::get('/workspace/address-availability', [FirstLoginWorkspaceController::class, 'availability'])
        ->middleware('throttle:60,1,store-address:')->name('workspace.first-login.availability');
    Route::get('/workspace/add-store', [FirstLoginWorkspaceController::class, 'addStore'])
        ->name('workspace.first-login.additional');
    Route::post('/workspace/add-store', [FirstLoginWorkspaceController::class, 'storeAdditional'])
        ->middleware('throttle:5,1,add-store:')->name('workspace.first-login.additional.store');
    Route::get('/workspace/open', \App\Http\Controllers\Onboarding\OpenWorkspaceController::class)
        ->middleware('tenant.access')->name('workspace.open');

    // Dashboard
    Route::middleware(['role:admin', 'tenant.access'])->prefix('workspace/purchase')->name('self-service.purchase')->group(function (): void {
        Route::get('/', [\App\Http\Controllers\Onboarding\SelfServicePurchaseController::class, 'show']);
        Route::post('/', [\App\Http\Controllers\Onboarding\SelfServicePurchaseController::class, 'checkout'])->middleware('throttle:5,1,self-service-checkout:')->name('.checkout');
        Route::get('/status', [\App\Http\Controllers\Onboarding\SelfServicePurchaseController::class, 'status'])->middleware('throttle:30,1,self-service-status:')->name('.status');
        Route::post('/portal', [\App\Http\Controllers\Onboarding\SelfServicePurchaseController::class, 'portal'])->middleware('throttle:5,1,self-service-portal:')->name('.portal');
        Route::put('/branches', [\App\Http\Controllers\Onboarding\SelfServicePurchaseController::class, 'branches'])->middleware('throttle:10,1,self-service-branches:')->name('.branches');
    });
    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->get('/workspace/guide', [\App\Http\Controllers\Onboarding\BranchSelectionController::class, 'guide'])->name('workspace.guide');
    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])->group(function () {
        Route::get('/dashboard', DashboardLaunchpad::class)->name('dashboard');
    });
    Route::middleware(['role:admin,manager,marketing_manager,member', 'tenant.access'])
        ->match(['GET', 'POST'], '/search', [GlobalSearchController::class, 'index'])
        ->name('app.search');

    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access', 'module:class_scheduling'])
        ->prefix('classes')
        ->name('class-scheduling.')
        ->group(function (): void {
            Route::get('/', [ClassSchedulingController::class, 'index'])->name('index');
            Route::post('/', [ClassSchedulingController::class, 'store'])->name('store');
            Route::put('/settings', [ClassSchedulingController::class, 'updateSettings'])->name('settings.update');
            Route::get('/{scheduledClass}', [ClassSchedulingController::class, 'show'])->name('show');
            Route::put('/{scheduledClass}', [ClassSchedulingController::class, 'update'])->name('update');
            Route::post('/enrollments/{enrollment}/reminders', [ClassSchedulingController::class, 'storeReminder'])->name('reminders.store');
        });

    Route::middleware(['role:admin,manager', 'tenant.access', 'module:plant_inventory'])
        ->prefix('inventory/plants')
        ->name('plant-inventory.')
        ->group(function (): void {
            Route::get('/', [PlantInventoryController::class, 'index'])->name('index');
            Route::post('/', [PlantInventoryController::class, 'store'])->name('store');
            Route::put('/{item}', [PlantInventoryController::class, 'update'])->name('update');
            Route::post('/{item}/adjustments', [PlantInventoryController::class, 'adjust'])->name('adjustments.store');
            Route::post('/{item}/archive', [PlantInventoryController::class, 'archive'])->name('archive');
        });

    Route::middleware(['role:admin'])
        ->get('/integrations/quickbooks', [QuickBooksConnectionController::class, 'index'])
        ->name('integrations.quickbooks.index');

    Route::middleware(['tenant.access', 'module:quickbooks'])
        ->prefix('workspaces/{tenant:slug}/integrations/quickbooks')
        ->name('integrations.quickbooks.')
        ->group(function (): void {
            Route::get('/connect', [QuickBooksConnectionController::class, 'connect'])->name('connect');
            Route::get('/documents/{document}', [QuickBooksConnectionController::class, 'document'])->name('documents.show');
        });

    Route::get('/integrations/quickbooks/callback', [QuickBooksConnectionController::class, 'callback'])
        ->name('integrations.quickbooks.callback');

    Route::get('/integrations/bouncie/callback', [BouncieConnectionController::class, 'callback'])
        ->name('integrations.bouncie.callback');

    Route::middleware(['role:admin'])
        ->get('/integrations/instagram', [InstagramConnectionController::class, 'index'])
        ->name('integrations.instagram.index');

    Route::middleware(['tenant.access', 'module:integrations'])
        ->prefix('workspaces/{tenant:slug}/integrations/instagram')
        ->name('integrations.instagram.')
        ->group(function (): void {
            Route::post('/subscribe', [InstagramConnectionController::class, 'subscribe'])->name('subscribe');
            Route::get('/connect', [InstagramConnectionController::class, 'connect'])->name('connect');
        });

    Route::get('/integrations/instagram/callback', [InstagramConnectionController::class, 'callback'])
        ->name('integrations.instagram.callback');

    Route::middleware(['tenant.access', 'module:quickbooks'])
        ->prefix('workspaces/{tenant:slug}/reports')
        ->name('quickbooks.reports.')
        ->group(function (): void {
            Route::get('/', [QuickBooksReportsController::class, 'index'])->name('index');
            Route::put('/settings', [QuickBooksReportsController::class, 'updateSettings'])->name('settings');
            Route::post('/refresh', [QuickBooksReportsController::class, 'refresh'])->name('refresh');
        });

    Route::middleware(['tenant.access', 'module:accounting_command_center'])
        ->prefix('workspaces/{tenant:slug}/accounting')
        ->name('accounting.')
        ->group(function (): void {
            Route::get('/', [AccountingCommandCenterController::class, 'index'])->name('index');
            Route::post('/setup/preset', [AccountingCommandCenterController::class, 'applyPreset'])->name('setup.preset');
            Route::put('/close/items/{item}', [AccountingCommandCenterController::class, 'updateCloseItem'])->name('close-items.update');
        });

    Route::middleware(['tenant.access', 'module:documents'])
        ->prefix('workspaces/{tenant:slug}/documents')
        ->name('documents.')
        ->group(function (): void {
            Route::get('/', [WorkspaceDocumentsController::class, 'index'])->name('index');
            Route::post('/', [WorkspaceDocumentsController::class, 'store'])->name('store');
            Route::get('/{asset}/preview', [WorkspaceDocumentsController::class, 'preview'])->name('preview');
            Route::get('/{asset}/download', [WorkspaceDocumentsController::class, 'download'])->name('download');
            Route::put('/{asset}/jobs', [WorkspaceDocumentsController::class, 'updateLinks'])->name('links');
            Route::delete('/{asset}', [WorkspaceDocumentsController::class, 'destroy'])->name('destroy');
        });

    Route::middleware(['tenant.access', 'module:estimator'])
        ->prefix('workspaces/{tenant:slug}/estimator')
        ->name('estimator.')
        ->group(function (): void {
            Route::get('/', [FieldServiceEstimatorController::class, 'index'])->name('index');
            Route::post('/candidates/rebuild', [FieldServiceEstimatorController::class, 'rebuild'])->name('candidates.rebuild');
            Route::post('/candidates/{candidate}/approve', [FieldServiceEstimatorController::class, 'approve'])->name('candidates.approve');
            Route::post('/candidates/{candidate}/archive', [FieldServiceEstimatorController::class, 'archiveCandidate'])->name('candidates.archive');
            Route::post('/price-book', [FieldServiceEstimatorController::class, 'storeItem'])->name('items.store');
            Route::put('/price-book/{item}', [FieldServiceEstimatorController::class, 'updateItem'])->name('items.update');
            Route::post('/estimates', [FieldServiceEstimatorController::class, 'store'])->name('store');
            Route::get('/estimates/{estimate}', [FieldServiceEstimatorController::class, 'show'])->name('show');
            Route::put('/estimates/{estimate}', [FieldServiceEstimatorController::class, 'update'])->name('update');
            Route::post('/estimates/{estimate}/duplicate', [FieldServiceEstimatorController::class, 'duplicate'])->name('duplicate');
        });

    Route::middleware(['role:admin', 'tenant.access'])
        ->get('/internal/onboarding/harness', [OnboardingHarnessController::class, 'show'])
        ->name('onboarding.harness');

    // Callback resolves tenant from owner/session-bound OAuth state, never the query.
    Route::get('/payments/stripe/return', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'stripeReturn'])->middleware('throttle:10,1')->name('tenant-payments.stripe.return');

    Route::middleware(['tenant.access'])->prefix('payments')->name('tenant-payments.')->group(function (): void {
        Route::get('/shop-pay', [\App\Http\Controllers\Billing\ShopPaySetupController::class, 'index'])->name('shop-pay.index');
        Route::post('/shop-pay', [\App\Http\Controllers\Billing\ShopPaySetupController::class, 'save'])->middleware('throttle:5,1')->name('shop-pay.save');
        Route::post('/shop-pay/verify', [\App\Http\Controllers\Billing\ShopPaySetupController::class, 'verify'])->middleware('throttle:3,1')->name('shop-pay.verify');
        Route::post('/shop-pay/availability', [\App\Http\Controllers\Billing\ShopPaySetupController::class, 'availability'])->middleware('throttle:5,1')->name('shop-pay.availability');
        Route::get('/', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'index'])->name('index');
        Route::post('/braintree/connect', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'braintreeConnect'])->middleware('throttle:5,1')->name('braintree.connect');
        Route::post('/braintree/{connection}/refresh', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'braintreeRefresh'])->whereNumber('connection')->middleware('throttle:5,1')->name('braintree.refresh');
        Route::post('/stripe/start', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'stripeStart'])->middleware('throttle:5,1')->name('stripe.start');
        Route::post('/stripe/connect', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'stripeConnect'])->middleware('throttle:5,1')->name('stripe.connect');
        Route::post('/stripe/session', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'stripeSession'])->middleware('throttle:10,1')->name('stripe.session');
        Route::post('/stripe/refresh', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'stripeRefresh'])->middleware('throttle:5,1')->name('stripe.refresh');
        Route::post('/paypal/start', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'paypalStart'])->middleware('throttle:5,1')->name('paypal.start');
        Route::get('/paypal/return', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'paypalReturn'])->middleware('throttle:10,1')->name('paypal.return');
        Route::post('/paypal/refresh', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'paypalRefresh'])->middleware('throttle:5,1')->name('paypal.refresh');
        Route::post('/paypal/disconnect', [\App\Http\Controllers\Billing\TenantPaymentSetupController::class, 'paypalDisconnect'])->name('paypal.disconnect');
    });

    Route::middleware(['tenant.access'])->prefix('workspace')->name('workspace-settings.')->controller(\App\Http\Controllers\WorkspaceSettingsController::class)->group(function (): void {
        Route::get('/settings', 'index')->name('index');
        Route::get('/settings/easypost', [\App\Http\Controllers\WebsiteCarrierSetupController::class, 'workspace'])->name('easypost');
        Route::post('/settings/easypost', [\App\Http\Controllers\WebsiteCarrierSetupController::class, 'saveWorkspace'])->name('easypost.save');
        Route::get('/settings/business', 'business')->name('business');
        Route::put('/settings/business', 'saveBusiness')->name('business.save');
        Route::post('/setup/invitation', \App\Http\Controllers\Onboarding\WorkspaceSetupInvitationController::class)
            ->name('invitation');
        Route::get('/setup', 'setup')->name('setup');
        Route::get('/setup/personal', [\App\Http\Controllers\Onboarding\WorkspaceSetupInvitationController::class, 'personal'])->name('personal');
        Route::post('/setup/personal/support', [\App\Http\Controllers\Onboarding\WorkspaceSetupInvitationController::class, 'requestSetupSupport'])->name('personal.support');
        Route::put('/setup/personal', [\App\Http\Controllers\Onboarding\WorkspaceSetupInvitationController::class, 'savePersonal'])->name('personal.save');
        Route::put('/setup/appearance', 'saveAppearance')->name('appearance.save');
        Route::put('/setup/preferences', 'preferences')->name('preferences');
    });

    // Canonical onboarding wizard UI (authenticated, tenant-aware). Uses the onboarding API seams; no redirects.
    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->get('/onboarding', \App\Livewire\Onboarding\Wizard::class)
        ->name('onboarding.wizard');

    // Canonical non-embedded Start Here (authenticated, tenant-aware). Reuses TenantCommercialExperienceService journey payload.
    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->get('/start', [CustomerStartHereController::class, 'show'])
        ->name('app.start');
    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->post('/start/setup-status', [CustomerStartHereController::class, 'updateSetupStatus'])
        ->name('app.setup-status.update');

    Route::middleware(['tenant.access', 'role:admin'])
        ->prefix('mail/setup')->name('mail.')->group(function (): void {
            Route::get('/', [TenantMailboxController::class, 'setup'])->name('setup');
            Route::post('/', [TenantMailboxController::class, 'signup'])->name('setup.store');
            Route::post('/domains/{domain}/cloudflare', [TenantMailboxController::class, 'setupCloudflare'])->name('setup.cloudflare');
            Route::post('/domains/{domain}/verify', [TenantMailboxController::class, 'verifyDomain'])->name('setup.verify');
        });

    Route::middleware(['tenant.access', 'module:email', 'role:admin,manager,marketing_manager,member,employee'])
        ->prefix('mail')->name('mail.')->group(function (): void {
            Route::get('/', [TenantMailboxController::class, 'index'])->name('index');
            Route::post('/domains', [TenantMailboxController::class, 'createDomain'])->name('domains.store');
            Route::post('/domains/{domain}/verify', [TenantMailboxController::class, 'verifyDomain'])->name('domains.verify');
            Route::post('/domains/{domain}/provision', [TenantMailboxController::class, 'provisionDomain'])->name('domains.provision');
            Route::post('/mailboxes', [TenantMailboxController::class, 'createMailbox'])->name('mailboxes.store');
            Route::post('/mailboxes/{mailbox}/provision', [TenantMailboxController::class, 'provisionMailbox'])->name('mailboxes.provision');
            Route::post('/mailboxes/{mailbox}/members', [TenantMailboxController::class, 'grant'])->name('mailboxes.members');
            Route::post('/mailboxes/{mailbox}/send', [TenantMailboxController::class, 'send'])->name('send');
            Route::post('/mailboxes/{mailbox}/messages/{message}/action', [TenantMailboxController::class, 'action'])->name('messages.action');
        });

    Route::middleware(['role:admin,manager,marketing_manager,member', 'tenant.access'])
        ->prefix('account-help')
        ->name('account-help.')
        ->group(function (): void {
            Route::get('/', [TenantSupportTicketController::class, 'index'])->name('index');
            Route::post('/', [TenantSupportTicketController::class, 'store'])->name('store');
            Route::get('/tickets/{ticket}', [TenantSupportTicketController::class, 'show'])->name('show');
            Route::post('/tickets/{ticket}/reply', [TenantSupportTicketController::class, 'reply'])->name('reply');
            Route::post('/bud/request', [TenantSupportTicketController::class, 'requestBud'])->name('bud.request');
            Route::post('/bud/ask', [TenantSupportTicketController::class, 'askBud'])->name('bud.ask');
            Route::post('/bud/ai/request', [TenantSupportTicketController::class, 'requestBudAi'])->name('bud.ai.request');
        });

    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->prefix('client/projects')
        ->name('client.projects.')
        ->group(function (): void {
            Route::get('/', [ClientProjectController::class, 'index'])->name('index');
            Route::get('/checklist', [\App\Http\Controllers\ClientProjectChecklistController::class, 'index'])->name('checklist');
            Route::patch('/checklist/tasks/{task}', [\App\Http\Controllers\ClientProjectChecklistController::class, 'update'])->whereNumber('task')->name('checklist.update');
            Route::get('/requests', [ClientProjectTicketController::class, 'index'])->name('requests.index');
            Route::get('/requests/{ticket}', [ClientProjectTicketController::class, 'show'])->name('requests.show');
            Route::get('/{project}/requests/create', [ClientProjectTicketController::class, 'create'])->name('requests.create');
            Route::post('/{project}/requests', [ClientProjectTicketController::class, 'store'])->name('requests.store');
            Route::get('/{project}', [ClientProjectController::class, 'show'])->name('show');
        });

    Route::middleware(['role:admin,manager,marketing_manager,member', 'tenant.access', 'module:field_service'])
        ->prefix('field-service')
        ->name('field-service.')
        ->group(function (): void {
            Route::get('/', [FieldServiceController::class, 'index'])->name('index');
            Route::get('/resources', [FieldServiceResourcesController::class, 'index'])->name('resources');
            Route::post('/resources/inventory', [FieldServiceResourcesController::class, 'storeItem'])->name('resources.inventory.store');
            Route::post('/resources/inventory/{item}/adjust', [FieldServiceResourcesController::class, 'adjustItem'])->name('resources.inventory.adjust');
            Route::post('/resources/vans/{vehicle}/stock', [FieldServiceResourcesController::class, 'transferVehicleStock'])->name('resources.vans.stock');
            Route::post('/resources/deployments', [FieldServiceResourcesController::class, 'deployCrew'])->name('resources.deployments.store');
            Route::post('/resources/deployments/use-stock', [FieldServiceResourcesController::class, 'consumeVehicleStock'])->name('resources.deployments.use-stock');
            Route::get('/jobs-data', [FieldServiceController::class, 'jobsData'])->name('jobs.data');
            Route::get('/address-suggestions', [FieldServiceController::class, 'addressSuggestions'])->middleware('throttle:30,1')->name('address-suggestions');
            Route::get('/address-suggestions/{placeId}', [FieldServiceController::class, 'addressDetails'])->middleware('throttle:30,1')->name('address-details');
            Route::patch('/jobs/{job}', [FieldServiceController::class, 'updateJobGrid'])->name('jobs.update');
            Route::post('/work-candidates/{candidate}/review', [FieldServiceController::class, 'reviewWorkCandidate'])->name('work-candidates.review');
            Route::get('/calendar', [FieldServiceController::class, 'calendar'])->name('calendar');
            Route::get('/payroll-hours', [FieldServiceController::class, 'payrollHours'])->name('payroll-hours');
            Route::post('/workforce-settings', [FieldServiceWorkforceController::class, 'updateSettings'])->name('workforce.settings.update');
            Route::post('/shifts', [FieldServiceWorkforceController::class, 'storeShift'])->name('shifts.store');
            Route::post('/shifts/{shift}/cancel', [FieldServiceWorkforceController::class, 'cancelShift'])->name('shifts.cancel');
            Route::post('/payroll-hours', [FieldServiceController::class, 'storeTimeEntry'])->name('payroll-hours.store');
            Route::post('/payroll-hours/{timeEntry}/review', [FieldServiceController::class, 'reviewTimeEntry'])->name('payroll-hours.review');
            Route::post('/payroll-timers/{timeSession}/review', [FieldServiceController::class, 'reviewTimerSession'])->name('payroll-timers.review');
            Route::post('/payroll-timers/{session}/change-request', [FieldServiceWorkforceController::class, 'requestSessionCorrection'])->name('payroll-timers.change-request');
            Route::post('/time-change-requests/{change}/resolve', [FieldServiceWorkforceController::class, 'resolveSessionCorrection'])->name('time-change-requests.resolve');
            Route::get('/payroll-hours-export', [FieldServiceController::class, 'exportTimeEntries'])->name('payroll-hours.export');
            Route::middleware('module:fleet_tracking')->prefix('fleet-tracking')->name('fleet-tracking.')->group(function (): void {
                Route::get('/', [FleetTrackingController::class, 'index'])->name('index');
                Route::get('/map', [FleetTrackingController::class, 'mapData'])->middleware('throttle:30,1')->name('map');
                Route::get('/map/vehicles/{vehicleId}/history', [FleetTrackingController::class, 'history'])->whereNumber('vehicleId')->middleware('throttle:240,1')->name('history');
                Route::post('/settings', [FleetTrackingController::class, 'updateSettings'])->name('settings.update');
                Route::post('/devices', [FleetTrackingController::class, 'storeDevice'])->name('devices.store');
                Route::post('/bouncie/sync-vehicles', [FleetTrackingController::class, 'syncBouncieVehicles'])->name('bouncie.sync-vehicles');
                Route::get('/bouncie/connect', [BouncieConnectionController::class, 'connect'])->name('bouncie.connect');
                Route::post('/bouncie/disconnect', [BouncieConnectionController::class, 'disconnect'])->name('bouncie.disconnect');
            });
            Route::post('/jobs', [FieldServiceController::class, 'storeJob'])->name('jobs.store');
            Route::get('/jobs/{job}', [FieldServiceController::class, 'showJob'])->name('jobs.show');
            Route::get('/jobs/{job}/updates', [FieldServiceController::class, 'jobUpdates'])->name('jobs.updates');
            Route::post('/jobs/{job}/details', [FieldServiceController::class, 'updateJobDetails'])->name('jobs.details.update');
            Route::post('/jobs/{job}/transitions', [FieldServiceController::class, 'transitionJob'])->name('jobs.transitions');
            Route::post('/jobs/{job}/notes', [FieldServiceController::class, 'storeNote'])->name('notes.store');
            Route::delete('/jobs/{job}/notes/{note}', [FieldServiceController::class, 'destroyNote'])->name('notes.destroy');
            Route::post('/jobs/{job}/tasks', [FieldServiceController::class, 'storeTask'])->name('tasks.store');
            Route::patch('/jobs/{job}/tasks/{task}', [FieldServiceController::class, 'updateTask'])->name('tasks.update');
            Route::post('/jobs/{job}/tasks/{task}/handoff', [FieldServiceController::class, 'handoffTask'])->name('tasks.handoff');
            Route::post('/jobs/{job}/photos', [FieldServiceController::class, 'storePhoto'])->name('photos.store');
            Route::delete('/jobs/{job}/assets/{asset}', [FieldServiceController::class, 'destroyJobAsset'])->name('assets.destroy');
            Route::post('/materials', [FieldServiceController::class, 'storeMaterial'])->name('materials.store');
            Route::post('/reminders', [FieldServiceController::class, 'updateReminderSettings'])->name('reminders.update');
            Route::post('/vehicles', [FieldServiceController::class, 'storeVehicle'])->name('vehicles.store');
        });

    Route::middleware(['role:admin,manager,marketing_manager,member', 'tenant.access', 'module:equipment_maintenance'])
        ->prefix('field-service/equipment')
        ->name('field-service.equipment.')
        ->group(function (): void {
            Route::get('/', [EquipmentMaintenanceController::class, 'index'])->name('index');
            Route::get('/calendar', [EquipmentMaintenanceController::class, 'calendar'])->name('calendar');
            Route::post('/', [EquipmentMaintenanceController::class, 'store'])->name('store');
            Route::get('/{equipment}', [EquipmentMaintenanceController::class, 'show'])->name('show');
            Route::post('/{equipment}/service-jobs', [EquipmentMaintenanceController::class, 'storeServiceJob'])->name('service-jobs.store');
        });

    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->prefix('custom-module-requests')
        ->name('custom-module-requests.')
        ->group(function (): void {
            Route::get('/', [CustomModuleRequestController::class, 'index'])->name('index');
            Route::get('/create', [CustomModuleRequestController::class, 'create'])->name('create');
            Route::post('/', [CustomModuleRequestController::class, 'store'])->name('store');
            Route::get('/{customModuleRequest}', [CustomModuleRequestController::class, 'show'])->name('show');
        });

    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->prefix('customer-loop')
        ->name('customer-loop.')
        ->controller(\App\Http\Controllers\CustomerLoopController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/{action}/prepare', 'prepare')->name('prepare');
            Route::post('/{action}/complete', 'complete')->name('complete');
            Route::post('/{action}/snooze', 'snooze')->name('snooze');
        });

    require __DIR__.'/sales-channels.php';

    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access', 'module:workflow_automations'])
        ->prefix('workflows')
        ->name('workflows.')
        ->controller(\App\Http\Controllers\WorkflowAutomationController::class)
        ->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/new', 'create')->name('create');
            Route::post('/', [\App\Http\Controllers\WorkflowStudioApiController::class, 'store'])->name('store');
            Route::post('/legacy', 'store')->name('legacy.store');
            Route::get('/component-catalog', [\App\Http\Controllers\WorkflowStudioApiController::class, 'catalog'])->name('studio.catalog');
            Route::get('/history', 'history')->name('history');
            Route::get('/connections', 'connections')->name('connections');
            Route::post('/connections/asana/connect', 'connectAsana')->name('connections.asana.connect');
            Route::post('/connections/asana/test', 'testAsanaConnection')->name('connections.asana.test');
            Route::post('/connections/asana/disconnect', 'disconnectAsana')->name('connections.asana.disconnect');
            Route::post('/connections/google-calendar/connect', 'connectGoogle')->name('connections.google.connect');
            Route::post('/connections/google-calendar/test', 'testGoogleConnection')->name('connections.google.test');
            Route::post('/connections/google-calendar/disconnect', 'disconnectGoogle')->name('connections.google.disconnect');
            Route::post('/connections/{provider}/connect', 'connectCommerce')->whereIn('provider', ['shopify', 'square', 'squarespace', 'wix'])->name('connections.commerce.connect');
            Route::get('/connections/{provider}/callback', 'commerceCallback')->whereIn('provider', ['shopify', 'square', 'squarespace', 'wix'])->name('connections.commerce.callback');
            Route::post('/connections/{provider}/{connection}/test', 'testCommerce')->whereIn('provider', ['shopify', 'square', 'squarespace', 'wix'])->name('connections.commerce.test');
            Route::post('/connections/{provider}/{connection}/disconnect', 'disconnectCommerce')->whereIn('provider', ['shopify', 'square', 'squarespace', 'wix'])->name('connections.commerce.disconnect');
            Route::get('/runs/{run}', 'run')->name('runs.show');
            Route::post('/runs/{run}/retry', 'retry')->name('runs.retry');
            Route::post('/runs/{run}/actions/retry', [\App\Http\Controllers\WorkflowStudioApiController::class, 'retryRun'])->name('studio.runs.retry');
            Route::get('/{workflow}/builder', [\App\Http\Controllers\WorkflowStudioApiController::class, 'load'])->name('studio.load');
            Route::put('/{workflow}/draft', [\App\Http\Controllers\WorkflowStudioApiController::class, 'save'])->name('studio.save');
            Route::post('/{workflow}/steps/{step}/test', [\App\Http\Controllers\WorkflowStudioApiController::class, 'testStep'])->name('studio.steps.test');
            Route::post('/{workflow}/test-run', [\App\Http\Controllers\WorkflowStudioApiController::class, 'testRun'])->name('studio.test-run');
            Route::post('/{workflow}/actions/publish', [\App\Http\Controllers\WorkflowStudioApiController::class, 'publish'])->name('studio.publish');
            Route::post('/{workflow}/actions/pause', [\App\Http\Controllers\WorkflowStudioApiController::class, 'pause'])->name('studio.pause');
            Route::post('/{workflow}/actions/resume', [\App\Http\Controllers\WorkflowStudioApiController::class, 'resume'])->name('studio.resume');
            Route::post('/{workflow}/actions/discard-held', [\App\Http\Controllers\WorkflowStudioApiController::class, 'discardHeld'])->name('studio.discard-held');
            Route::get('/{workflow}', 'show')->name('show');
            Route::put('/{workflow}', 'update')->name('update');
            Route::post('/{workflow}/test-trigger', 'testTrigger')->name('test-trigger');
            Route::post('/{workflow}/test-action', 'testAction')->name('test-action');
            Route::post('/{workflow}/publish', 'publish')->name('publish');
            Route::post('/{workflow}/pause', 'pause')->name('pause');
            Route::post('/{workflow}/resume', 'resume')->name('resume');
            Route::post('/{workflow}/run', 'runNow')->name('run');
        });

    // Guarded hosted billing handoff (Stripe hosted checkout / billing portal). Read-only on our side; no plan mutation.
    Route::middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->prefix('billing')
        ->name('billing.')
        ->group(function (): void {
            Route::post('/checkout', [\App\Http\Controllers\Billing\HostedBillingController::class, 'checkout'])
                ->name('checkout');
            Route::post('/addons/{addonKey}/checkout', [\App\Http\Controllers\Billing\HostedBillingController::class, 'addonCheckout'])
                ->where('addonKey', '[a-z0-9_]+')
                ->name('addons.checkout');
            Route::post('/portal', [\App\Http\Controllers\Billing\HostedBillingController::class, 'portal'])
                ->name('portal');
            Route::post('/messaging-credit', [\App\Http\Controllers\Billing\MessagingCreditController::class, 'checkout'])
                ->name('messaging-credit.checkout');
        });

    /*
    |--------------------------------------------------------------------------
    | Onboarding Wizard Contracts (Stage 1A seam)
    |--------------------------------------------------------------------------
    |
    | UI-agnostic authenticated endpoints for wizard clients.
    |
    */
    Route::prefix('api/onboarding')
        ->name('onboarding.api.')
        ->middleware(['role:admin,manager,marketing_manager', 'tenant.access'])
        ->group(function (): void {
            Route::get('/wizard-contract', [OnboardingWizardApiController::class, 'contract'])
                ->name('contract');
            Route::post('/blueprint-draft', [OnboardingWizardApiController::class, 'autosaveDraft'])
                ->name('draft.autosave');
            Route::post('/blueprint-finalize', [OnboardingWizardApiController::class, 'finalizeBlueprint'])
                ->name('blueprint.finalize');

            // Internal seam for validating blueprint->fresh-tenant provisioning (no UI).
            Route::post('/blueprint-provision-production-tenant', [OnboardingProvisioningApiController::class, 'provisionProductionTenant'])
                ->middleware(['role:admin'])
                ->name('blueprint.provision-production');

            Route::get('/blueprint-provisioning-status', [OnboardingProvisioningApiController::class, 'provisioningStatus'])
                ->middleware(['role:admin'])
                ->name('blueprint.provisioning-status');

            Route::get('/blueprint-provisioning-handoff', [OnboardingProvisioningApiController::class, 'provisioningHandoff'])
                ->middleware(['role:admin'])
                ->name('blueprint.provisioning-handoff');

            Route::get('/blueprint-provisioning-handoff-payload', [OnboardingProvisioningApiController::class, 'provisioningHandoffPayload'])
                ->middleware(['role:admin'])
                ->name('blueprint.provisioning-handoff-payload');

            Route::get('/blueprint-provisioning-open-context', [OnboardingProvisioningApiController::class, 'provisioningOpenContext'])
                ->middleware(['role:admin'])
                ->name('blueprint.provisioning-open-context');

            Route::get('/blueprint-post-provisioning-summary', [OnboardingProvisioningApiController::class, 'postProvisioningSummary'])
                ->middleware(['role:admin'])
                ->name('blueprint.post-provisioning-summary');

            Route::post('/acknowledge-first-open', [OnboardingProvisioningApiController::class, 'acknowledgeFirstOpen'])
                ->middleware(['role:admin'])
                ->name('acknowledge-first-open');
        });

    /*
    |--------------------------------------------------------------------------
    | Production OS
    |--------------------------------------------------------------------------
    */

    // Shipping
    Route::middleware(['role:admin,manager'])->group(function () {
        Route::get('/shipping/orders', ShippingOrders::class)
            ->name('shipping.orders');
    });

    Route::middleware(['role:admin,manager', 'tenant.access'])
        ->get('/operations/orders/printing/test.pdf', [\App\Http\Controllers\Shipping\CompactOrderController::class, 'calibration'])
        ->name('operations-orders.print-test');
    Route::middleware(['role:admin,manager', 'tenant.access'])
        ->get('/operations/orders/{source}/{order}', \App\Http\Controllers\Shipping\CompactOrderController::class)
        ->whereIn('source', ['shopify', 'native'])->whereNumber('order')->name('operations-orders.show');

    Route::middleware(['role:admin,manager', 'tenant.access', 'throttle:30,1'])
        ->post('/operations/orders/{source}/{order}/rates', [\App\Http\Controllers\Shipping\CompactOrderController::class, 'rates'])
        ->whereIn('source', ['shopify', 'native'])->whereNumber('order')->name('operations-orders.rates');

    // Pouring
    Route::middleware(['role:admin,manager,pouring'])->group(function () {
        Route::get('/pouring', PouringStacks::class)->name('pouring.index');
        Route::get('/pouring/queue', PouringStacks::class)->name('pouring.queue');
        Route::get('/pouring/stack/{channel}', PouringStackOrders::class)->name('pouring.stack');
        Route::get('/pouring/order/{order}', PouringOrderDetail::class)->name('pouring.order');
        Route::get('/pouring/all-candles', PouringAllCandles::class)->name('pouring.all-candles');
        Route::get('/pouring/calendar', PouringCalendar::class)->name('pouring.calendar');
        Route::get('/pouring/timeline', PouringTimeline::class)->name('pouring.timeline');
        Route::get('/pouring/bulk', PouringAllCandles::class)->name('pouring.bulk');
    });
    Route::middleware(['role:admin,manager'])->group(function () {
        Route::get('/retail/plan', RetailPlan::class)->name('retail.plan');
    });

    // Admin landing page
    Route::middleware(['role:admin,manager'])->group(function () {
        Route::get('/admin', AdminHome::class)
            ->middleware(\App\Http\Middleware\RedirectLegacyTeamAccess::class)
            ->name('admin.index');

        Route::get('/admin/catalog', function () {
            return redirect()->route('admin.index', ['tab' => 'catalog']);
        })->name('admin.catalog');
        Route::get('/admin/system-controls', function () {
            return redirect()->route('admin.index');
        });
        Route::get('/admin/scent-intake', function (Request $request) {
            return redirect()->route('admin.index', array_merge(
                ['tab' => 'scent-intake'],
                $request->query()
            ));
        })->name('admin.scent-intake');

        Route::get('/admin/mapping-exceptions', function (Request $request) {
            return redirect()->route('admin.index', array_merge(
                ['tab' => 'scent-intake'],
                $request->query()
            ));
        })->name('admin.mapping-exceptions');

        Route::get('/admin/import-runs', AdminImportRuns::class)
            ->name('admin.import-runs');

        // Optional direct module routes
        Route::get('/admin/users', AdminUsersIndex::class)->middleware('tenant.access')->name('admin.users');
        Route::middleware('tenant.access')->group(function (): void {
            Route::get('/admin/wholesale/applications', [WholesaleApplicationInboxController::class, 'index'])->name('admin.wholesale.applications');
            Route::get('/admin/wholesale/applications/{accessRequest}', [WholesaleApplicationInboxController::class, 'show'])->name('admin.wholesale.applications.show');
            Route::post('/admin/wholesale/applications/{accessRequest}/approve', [WholesaleApplicationInboxController::class, 'approve'])->name('admin.wholesale.applications.approve');
            Route::post('/admin/wholesale/applications/{accessRequest}/reject', [WholesaleApplicationInboxController::class, 'reject'])->name('admin.wholesale.applications.reject');
            Route::post('/admin/wholesale/applications/{accessRequest}/resend-activation', [WholesaleApplicationInboxController::class, 'resendActivation'])->name('admin.wholesale.applications.resend-activation');
        });
        Route::get('/admin/catalog/scents', AdminScentsCrud::class)->name('admin.catalog.scents');
        Route::get('/admin/catalog/costs', AdminCostsCrud::class)->name('admin.catalog.costs');
        Route::get('/admin/catalog/sizes', AdminSizesCrud::class)->name('admin.catalog.sizes');
        Route::get('/admin/catalog/wicks', AdminWicksCrud::class)->name('admin.catalog.wicks');
        Route::get('/admin/wholesale/custom-scents', AdminWholesaleCustomScentsCrud::class)->name('admin.wholesale.custom-scents');
        Route::get('/admin/oils/blends', AdminOilBlendsCrud::class)->name('admin.oils.blends');
        Route::get('/admin/oils/abbreviations', AdminOilAbbreviationsCrud::class)->name('admin.oils.abbreviations');
        Route::get('/admin/master-data', [AdminMasterDataController::class, 'index'])->name('admin.master.ui');
        Route::get('/admin/scent-wizard', AdminScentWizard::class)->name('admin.scent-wizard');
        Route::post('/admin/master-data/{resource}/bulk-update', [AdminMasterDataController::class, 'bulkUpdate'])->name('admin.master.bulk-update');
        Route::get('/admin/master/{resource}', [AdminMasterDataController::class, 'list'])->name('admin.master.index-data');
        Route::post('/admin/master/{resource}', [AdminMasterDataController::class, 'store'])->name('admin.master.store');
        Route::patch('/admin/master/{resource}/{record}', [AdminMasterDataController::class, 'update'])->name('admin.master.update');
        Route::delete('/admin/master/{resource}/{record}', [AdminMasterDataController::class, 'destroy'])->name('admin.master.destroy');

        // Admin tools
        Route::post('/admin/tools/clear-orders', function () {
            \DB::transaction(function () {
                \App\Models\MappingException::query()->delete();
                \App\Models\ShopifyImportException::query()->delete();
                \App\Models\OrderLine::query()->delete();
                \App\Models\Order::query()->delete();
                if (\Schema::hasTable('shopify_import_runs')) {
                    \App\Models\ShopifyImportRun::query()->delete();
                }
            });

            return back()->with('status', 'Orders cleared.');
        })->name('admin.tools.clear-orders');

        Route::post('/admin/tools/import/retail', function () {
            Artisan::call('shopify:import-orders', ['store' => 'retail', '--days' => 200]);

            return back()->with('status', 'Retail import started.');
        })->name('admin.tools.import-retail');

        Route::post('/admin/tools/import/wholesale', function () {
            Artisan::call('shopify:import-orders', ['store' => 'wholesale', '--days' => 200]);

            return back()->with('status', 'Wholesale import started.');
        })->name('admin.tools.import-wholesale');

        Route::post('/admin/tools/import-market-boxes', function () {
            Artisan::call('markets:import-boxes');

            return back()->with('status', trim(Artisan::output()) ?: 'Market box import started.');
        })->name('admin.tools.import-market-boxes');
    });

    // Analytics
    Route::middleware(['role:admin,manager'])->group(function () {
        Route::view('/analytics', 'analytics.index')
            ->name('analytics.index');
    });

    // Branches is the shared tenant catalog. Keep it available without granting
    // access to the broader Marketing workspace or its mutation actions.
    Route::middleware(['role:admin,marketing_manager,manager,member,pouring', 'tenant.access'])
        ->prefix('marketing')
        ->name('marketing.')
        ->group(function (): void {
            Route::get('/modules', [MarketingModuleStoreController::class, 'index'])->name('modules');
            Route::put('/modules/{moduleKey}/menu', [MarketingModuleStoreController::class, 'menu'])
                ->where('moduleKey', '[a-z0-9_]+')->name('modules.menu');
        });

    // Marketing
    Route::middleware(['role:admin,marketing_manager,manager'])
        ->prefix('marketing')
        ->name('marketing.')
        ->group(function () {
            Route::middleware(['tenant.access'])->group(function (): void {
                require __DIR__.'/advanced-diagnostics.php';
                Route::get('/results', [MarketingResultsController::class, 'show'])
                    ->middleware('module:reporting')
                    ->name('results');
                Route::get('/weekly-recap/{metric}', [\App\Http\Controllers\Marketing\WeeklyRecapActivityController::class, 'show'])->name('weekly-recap.activity');
                Route::get('/customers', [MarketingCustomersController::class, 'index'])->name('customers');
                Route::get('/customers/data', [MarketingCustomersController::class, 'data'])->name('customers.data');
                Route::post('/customers/bulk-archive', [MarketingCustomersController::class, 'bulkArchive'])->name('customers.bulk-archive');
                Route::get('/customers/create', [MarketingCustomersController::class, 'create'])->name('customers.create');
                Route::post('/customers/create', [MarketingCustomersController::class, 'storeCreate'])->name('customers.store-create');
                Route::post('/customers/import/preview', [MarketingCustomersController::class, 'previewContacts'])->name('customers.import.preview');
                Route::post('/customers/import', [MarketingCustomersController::class, 'importContacts'])->name('customers.import');
                Route::get('/customers/export.csv', [MarketingCustomersController::class, 'exportContacts'])->name('customers.export');
                Route::get('/customers/{marketingProfile}', [MarketingCustomersController::class, 'show'])->name('customers.show');
                Route::get('/customers/{marketingProfile}/email-deliveries/export', [MarketingCustomersController::class, 'exportEmailDeliveries'])
                    ->name('customers.email-deliveries.export');
                Route::patch('/customers/{marketingProfile}', [MarketingCustomersController::class, 'update'])->name('customers.update');
                Route::post('/customers/{marketingProfile}/commerce-sources', [MarketingCustomersController::class, 'linkCommerceSource'])->name('customers.commerce-sources.store');
                Route::post('/customers/{marketingProfile}/birthday', [MarketingCustomersController::class, 'updateBirthday'])->name('customers.update-birthday');
                Route::post('/customers/{marketingProfile}/consent', [MarketingCustomersController::class, 'updateConsent'])->name('customers.update-consent');
                Route::post('/customers/{marketingProfile}/candle-cash/grant', [MarketingCustomersController::class, 'grantCandleCash'])->name('customers.candle-cash.grant');
                Route::post('/customers/{marketingProfile}/candle-cash/redeem', [MarketingCustomersController::class, 'redeemCandleCash'])->name('customers.candle-cash.redeem');
                Route::post('/customers/{marketingProfile}/candle-cash/redemptions/{redemption}/mark-redeemed', [MarketingCustomersController::class, 'markCandleCashRedemptionRedeemed'])
                    ->name('customers.candle-cash.redemptions.mark-redeemed');
                Route::post('/customers/{marketingProfile}/candle-cash/redemptions/{redemption}/cancel', [MarketingCustomersController::class, 'cancelCandleCashRedemption'])
                    ->name('customers.candle-cash.redemptions.cancel');
            });
            Route::middleware(['role:admin,marketing_manager', \App\Http\Middleware\EnsureStoreMarketingAccess::class])->group(function (): void {
                Route::get('/', [MarketingPagesController::class, 'show'])
                    ->defaults('section', 'overview')
                    ->name('overview');
                Route::get('/messages', [MarketingPagesController::class, 'show'])
                    ->defaults('section', 'messages')
                    ->name('messages');
                Route::get('/messages/send', [MarketingMessagesController::class, 'send'])->name('messages.send');
                Route::get('/messages/deliveries', [MarketingMessagesController::class, 'deliveries'])->name('messages.deliveries');
                Route::get('/messages/search-customers', [MarketingMessagesController::class, 'searchCustomers'])->name('messages.search-customers');
                Route::post('/messages/save-audience', [MarketingMessagesController::class, 'saveAudience'])->name('messages.save-audience');
                Route::post('/messages/save-message', [MarketingMessagesController::class, 'saveMessage'])->name('messages.save-message');
                Route::post('/messages/set-step', [MarketingMessagesController::class, 'setStep'])->name('messages.set-step');
                Route::post('/messages/send-test', [MarketingMessagesController::class, 'sendTest'])->name('messages.send-test');
                Route::post('/messages/execute', [MarketingMessagesController::class, 'executeSend'])->name('messages.execute');
                Route::post('/messages/reset', [MarketingMessagesController::class, 'resetWizard'])->name('messages.reset');
                Route::get('/send/all-opted-in', [MarketingAllOptedInSendController::class, 'show'])->name('send.all-opted-in');
                Route::post('/send/all-opted-in', [MarketingAllOptedInSendController::class, 'submit'])->name('send.all-opted-in.submit');
                Route::get('/identity-review', [MarketingIdentityReviewController::class, 'index'])->name('identity-review');
                Route::get('/identity-review/{review}', [MarketingIdentityReviewController::class, 'show'])->name('identity-review.show');
                Route::post('/identity-review/{review}/resolve-existing', [MarketingIdentityReviewController::class, 'resolveExisting'])->name('identity-review.resolve-existing');
                Route::post('/identity-review/{review}/resolve-new', [MarketingIdentityReviewController::class, 'resolveNew'])->name('identity-review.resolve-new');
                Route::post('/identity-review/{review}/ignore', [MarketingIdentityReviewController::class, 'ignore'])->name('identity-review.ignore');
                Route::get('/orders', [MarketingPagesController::class, 'show'])
                    ->defaults('section', 'orders')
                    ->name('orders');
                Route::get('/groups', [MarketingGroupsController::class, 'index'])->name('groups');
                Route::get('/groups/create', [MarketingGroupsController::class, 'create'])->name('groups.create');
                Route::post('/groups', [MarketingGroupsController::class, 'store'])->name('groups.store');
                Route::get('/groups/{group}', [MarketingGroupsController::class, 'show'])->name('groups.show');
                Route::get('/groups/{group}/edit', [MarketingGroupsController::class, 'edit'])->name('groups.edit');
                Route::patch('/groups/{group}', [MarketingGroupsController::class, 'update'])->name('groups.update');
                Route::post('/groups/{group}/members', [MarketingGroupsController::class, 'addMember'])->name('groups.members.add');
                Route::delete('/groups/{group}/members/{marketingProfile}', [MarketingGroupsController::class, 'removeMember'])->name('groups.members.remove');
                Route::post('/groups/{group}/import-csv', [MarketingGroupsController::class, 'importCsv'])->name('groups.import-csv');
                Route::get('/groups/{group}/send', [MarketingGroupsController::class, 'sendForm'])->name('groups.send');
                Route::post('/groups/{group}/send', [MarketingGroupsController::class, 'send'])->name('groups.send.execute');
                Route::get('/segments', [MarketingSegmentsController::class, 'index'])->name('segments');
                Route::get('/segments/create', [MarketingSegmentsController::class, 'create'])->name('segments.create');
                Route::post('/segments', [MarketingSegmentsController::class, 'store'])->name('segments.store');
                Route::get('/segments/{segment}/edit', [MarketingSegmentsController::class, 'edit'])->name('segments.edit');
                Route::patch('/segments/{segment}', [MarketingSegmentsController::class, 'update'])->name('segments.update');
                Route::get('/segments/{segment}/preview', [MarketingSegmentsController::class, 'preview'])->name('segments.preview');
                Route::post('/segments/{segment}/duplicate', [MarketingSegmentsController::class, 'duplicate'])->name('segments.duplicate');
                Route::post('/segments/{segment}/archive', [MarketingSegmentsController::class, 'archive'])->name('segments.archive');

                Route::get('/campaigns', [MarketingCampaignsController::class, 'index'])->name('campaigns');
                Route::get('/campaigns/create', [MarketingCampaignsController::class, 'create'])->name('campaigns.create');
                Route::post('/campaigns', [MarketingCampaignsController::class, 'store'])->name('campaigns.store');
                Route::get('/campaigns/{campaign}', [MarketingCampaignsController::class, 'show'])->name('campaigns.show');
                Route::get('/campaigns/{campaign}/edit', [MarketingCampaignsController::class, 'edit'])->name('campaigns.edit');
                Route::patch('/campaigns/{campaign}', [MarketingCampaignsController::class, 'update'])->name('campaigns.update');
                Route::post('/campaigns/{campaign}/prepare-recipients', [MarketingCampaignsController::class, 'prepareRecipients'])->name('campaigns.prepare-recipients');
                Route::post('/campaigns/{campaign}/variants', [MarketingCampaignsController::class, 'addVariant'])->name('campaigns.variants.store');
                Route::patch('/campaigns/{campaign}/variants/{variant}', [MarketingCampaignsController::class, 'updateVariant'])->name('campaigns.variants.update');
                Route::post('/campaigns/{campaign}/approve-batch', [MarketingCampaignsController::class, 'approveBatch'])->name('campaigns.approve-batch');
                Route::post('/campaigns/{campaign}/recipients/{recipient}/approve', [MarketingCampaignsController::class, 'approveRecipient'])->name('campaigns.recipients.approve');
                Route::post('/campaigns/{campaign}/recipients/{recipient}/reject', [MarketingCampaignsController::class, 'rejectRecipient'])->name('campaigns.recipients.reject');
                Route::post('/campaigns/{campaign}/send-approved-sms', [MarketingCampaignsController::class, 'sendApprovedSms'])->name('campaigns.send-approved-sms');
                Route::post('/campaigns/{campaign}/issue-subscriber-reward', [MarketingCampaignsController::class, 'issueSubscriberReward'])->name('campaigns.issue-subscriber-reward');
                Route::post('/campaigns/{campaign}/send-selected-sms', [MarketingCampaignsController::class, 'sendSelectedSms'])->name('campaigns.send-selected-sms');
                Route::post('/campaigns/{campaign}/recipients/{recipient}/retry-sms', [MarketingCampaignsController::class, 'retryRecipientSms'])->name('campaigns.recipients.retry-sms');
                Route::post('/campaigns/{campaign}/send-approved-email', [MarketingCampaignsController::class, 'sendApprovedEmail'])->name('campaigns.send-approved-email');
                Route::post('/campaigns/{campaign}/send-selected-email', [MarketingCampaignsController::class, 'sendSelectedEmail'])->name('campaigns.send-selected-email');
                Route::post('/campaigns/{campaign}/recipients/{recipient}/retry-email', [MarketingCampaignsController::class, 'retryRecipientEmail'])->name('campaigns.recipients.retry-email');
                Route::post('/campaigns/{campaign}/send-smoke-test-email', [MarketingCampaignsController::class, 'sendSmokeTestEmail'])->name('campaigns.send-smoke-test-email');
                Route::post('/campaigns/{campaign}/recommendations/generate', [MarketingCampaignsController::class, 'generateRecommendations'])->name('campaigns.recommendations.generate');
                Route::post('/campaigns/{campaign}/add-profile', [MarketingCampaignsController::class, 'addProfileRecipient'])->name('campaigns.add-profile');

                Route::get('/automations', [MarketingPagesController::class, 'show'])
                    ->defaults('section', 'automations')
                    ->name('automations');
                Route::post('/automations/{workflow}/prepare', [MarketingPagesController::class, 'prepareAutomationWorkflow'])
                    ->name('automations.prepare');
                Route::get('/message-templates', [MarketingMessageTemplatesController::class, 'index'])->name('message-templates');
                Route::get('/message-templates/create', [MarketingMessageTemplatesController::class, 'create'])->name('message-templates.create');
                Route::post('/message-templates', [MarketingMessageTemplatesController::class, 'store'])->name('message-templates.store');
                Route::get('/message-templates/{template}/edit', [MarketingMessageTemplatesController::class, 'edit'])->name('message-templates.edit');
                Route::patch('/message-templates/{template}', [MarketingMessageTemplatesController::class, 'update'])->name('message-templates.update');
                Route::get('/message-templates/{template}/preview', [MarketingMessageTemplatesController::class, 'preview'])->name('message-templates.preview');

                Route::get('/recommendations', [MarketingRecommendationsController::class, 'index'])->name('recommendations');
                Route::post('/recommendations/generate-global', [MarketingRecommendationsController::class, 'generateGlobal'])->name('recommendations.generate-global');
                Route::post('/recommendations/profile/{profile}', [MarketingRecommendationsController::class, 'createForProfile'])->name('recommendations.create-for-profile');
                Route::post('/recommendations/{recommendation}/approve', [MarketingRecommendationsController::class, 'approve'])->name('recommendations.approve');
                Route::post('/recommendations/{recommendation}/reject', [MarketingRecommendationsController::class, 'reject'])->name('recommendations.reject');
                Route::post('/recommendations/{recommendation}/dismiss', [MarketingRecommendationsController::class, 'dismiss'])->name('recommendations.dismiss');
                Route::get('/candle-cash', [CandleCashPagesController::class, 'dashboard'])->name('candle-cash');
                Route::prefix('candle-cash')
                    ->name('candle-cash.')
                    ->group(function () {
                        Route::get('/tasks', [CandleCashPagesController::class, 'tasks'])->name('tasks');
                        Route::post('/tasks', [CandleCashPagesController::class, 'storeTask'])->name('tasks.store');
                        Route::patch('/tasks/{task}', [CandleCashPagesController::class, 'updateTask'])->name('tasks.update');
                        Route::post('/tasks/{task}/toggle', [CandleCashPagesController::class, 'toggleTask'])->name('tasks.toggle');
                        Route::post('/tasks/{task}/archive', [CandleCashPagesController::class, 'archiveTask'])->name('tasks.archive');
                        Route::get('/redeem', [CandleCashPagesController::class, 'redeem'])->name('redeem');
                        Route::patch('/redeem/{reward}', [CandleCashPagesController::class, 'updateReward'])->name('redeem.update');
                        Route::get('/queue', [CandleCashPagesController::class, 'queue'])->name('queue');
                        Route::post('/queue/{completion}/approve', [CandleCashPagesController::class, 'approveCompletion'])->name('queue.approve');
                        Route::post('/queue/{completion}/reject', [CandleCashPagesController::class, 'rejectCompletion'])->name('queue.reject');
                        Route::get('/reviews', [CandleCashPagesController::class, 'reviews'])->name('reviews');
                        Route::post('/reviews/{review}/approve', [CandleCashPagesController::class, 'approveReview'])->name('reviews.approve');
                        Route::post('/reviews/{review}/reject', [CandleCashPagesController::class, 'rejectReview'])->name('reviews.reject');
                        Route::post('/reviews/{review}/response', [CandleCashPagesController::class, 'respondToReview'])->name('reviews.response');
                        Route::post('/reviews/{review}/update', [CandleCashPagesController::class, 'updateReview'])->name('reviews.update');
                        Route::post('/reviews/{review}/delete', [CandleCashPagesController::class, 'deleteReview'])->name('reviews.delete');
                        Route::post('/reviews/{review}/resend-notification', [CandleCashPagesController::class, 'resendReviewNotification'])->name('reviews.resend-notification');
                        Route::get('/customers', [CandleCashPagesController::class, 'customers'])->name('customers');
                        Route::post('/customers/{marketingProfile}/adjust', [CandleCashPagesController::class, 'adjustCustomer'])->name('customers.adjust');
                        Route::get('/gifts-report', [CandleCashPagesController::class, 'giftsReport'])->name('gifts-report');
                        Route::get('/referrals', [CandleCashPagesController::class, 'referrals'])->name('referrals');
                        Route::post('/referrals/{referral}/reprocess', [CandleCashPagesController::class, 'reprocessReferral'])->name('referrals.reprocess');
                        Route::get('/settings', [CandleCashPagesController::class, 'settings'])->name('settings');
                        Route::post('/settings', [CandleCashPagesController::class, 'saveSettings'])->name('settings.save');
                        Route::get('/google-business/connect', [GoogleBusinessProfileController::class, 'connect'])->name('google-business.connect');
                        Route::get('/google-business/status', [GoogleBusinessProfileController::class, 'status'])->name('google-business.status');
                        Route::post('/google-business/disconnect', [GoogleBusinessProfileController::class, 'disconnect'])->name('google-business.disconnect');
                        Route::post('/google-business/sync', [GoogleBusinessProfileController::class, 'sync'])->name('google-business.sync');
                        Route::post('/google-business/select-location', [GoogleBusinessProfileController::class, 'selectLocation'])->name('google-business.select-location');
                    });
                Route::middleware(['tenant.access'])->group(function (): void {
                    Route::get('/operations/reconciliation', [MarketingOperationsController::class, 'reconciliation'])
                        ->name('operations.reconciliation');
                    Route::post('/operations/reconciliation/issues/{event}/resolve', [MarketingOperationsController::class, 'resolveIssue'])
                        ->name('operations.reconciliation.issues.resolve');
                    Route::post('/operations/reconciliation/retry', [MarketingOperationsController::class, 'retryReconciliation'])
                        ->name('operations.reconciliation.retry');
                    Route::post('/operations/reconciliation/redemptions/{redemption}/mark-redeemed', [MarketingOperationsController::class, 'markRedemptionRedeemed'])
                        ->name('operations.reconciliation.redemptions.mark-redeemed');
                    Route::get('/operations/storefront/redemption-debug', [MarketingOperationsController::class, 'storefrontRedemptionDebug'])
                        ->name('operations.storefront-redemption-debug');
                });
                Route::get('/reviews', [MarketingPagesController::class, 'show'])
                    ->defaults('section', 'reviews')
                    ->name('reviews');
                Route::middleware(['tenant.access'])->group(function (): void {
                    Route::post('/modules/{moduleKey}/activate', [MarketingModuleStoreController::class, 'activate'])->name('modules.activate');
                    Route::post('/modules/{moduleKey}/request', [MarketingModuleStoreController::class, 'requestAccess'])->name('modules.request');
                });
                Route::get('/wishlist', [MarketingWishlistController::class, 'index'])->name('wishlist');
                Route::post('/wishlist/items/{item}/prepare-outreach', [MarketingWishlistController::class, 'prepareOutreach'])->name('wishlist.prepare-outreach');
                Route::post('/wishlist/queue/{queue}/send', [MarketingWishlistController::class, 'sendOutreach'])->name('wishlist.send-outreach');
                Route::get('/settings', [MarketingPagesController::class, 'show'])
                    ->defaults('section', 'settings')
                    ->name('settings');
                Route::post('/settings', [MarketingPagesController::class, 'saveSettings'])
                    ->name('settings.save');
                Route::middleware(['tenant.access'])->group(function (): void {
                    Route::get('/providers-integrations', [MarketingProvidersIntegrationsController::class, 'index'])
                        ->name('providers-integrations');
                    Route::get('/providers-integrations/shopify-customer-sync-health', [MarketingProvidersIntegrationsController::class, 'shopifyCustomerSyncHealth'])
                        ->name('providers-integrations.shopify-customer-sync-health');
                    Route::post('/providers-integrations/workflow-automations', [MarketingProvidersIntegrationsController::class, 'saveWorkflowAutomation'])
                        ->middleware('module:workflow_automations')
                        ->name('providers-integrations.workflow-automations.save');
                    Route::post('/providers-integrations/sync-square', [MarketingProvidersIntegrationsController::class, 'runSquareSync'])
                        ->name('providers-integrations.sync-square');
                    Route::post('/providers-integrations/import-legacy', [MarketingProvidersIntegrationsController::class, 'importLegacy'])
                        ->name('providers-integrations.import-legacy');
                    Route::get('/providers-integrations/event-mappings/create', [MarketingProvidersIntegrationsController::class, 'createMapping'])
                        ->name('providers-integrations.mappings.create');
                    Route::post('/providers-integrations/event-mappings', [MarketingProvidersIntegrationsController::class, 'storeMapping'])
                        ->name('providers-integrations.mappings.store');
                    Route::get('/providers-integrations/event-mappings/{mapping}', [MarketingProvidersIntegrationsController::class, 'editMapping'])
                        ->name('providers-integrations.mappings.edit');
                    Route::patch('/providers-integrations/event-mappings/{mapping}', [MarketingProvidersIntegrationsController::class, 'updateMapping'])
                        ->name('providers-integrations.mappings.update');
                });
                Route::get('/suppression-consent', [MarketingPagesController::class, 'show'])
                    ->defaults('section', 'suppression-consent')
                    ->name('suppression-consent');
            });
        });

    Route::get('/marketing/candle-cash/google-business/callback', [GoogleBusinessProfileController::class, 'callback'])
        ->name('marketing.candle-cash.google-business.callback');
    Route::get('/marketing/providers-integrations/workflow-automations/asana/callback', [MarketingProvidersIntegrationsController::class, 'workflowAsanaCallback'])
        ->name('marketing.providers-integrations.workflow-automations.asana.callback');
    Route::get('/marketing/providers-integrations/workflow-automations/google-calendar/callback', [MarketingProvidersIntegrationsController::class, 'workflowGoogleCalendarCallback'])
        ->name('marketing.providers-integrations.workflow-automations.google-calendar.callback');

    // Keep accepting the older callback paths already registered in Google Cloud
    // so production OAuth can recover without waiting on a console-side change.
    Route::get('/apps/forestry/google/oauth', [GoogleBusinessProfileController::class, 'callback'])
        ->name('marketing.candle-cash.google-business.callback.legacy');
    Route::get('/apps/forestry/google/oauth,', [GoogleBusinessProfileController::class, 'callback'])
        ->name('marketing.candle-cash.google-business.callback.legacy-comma');
    Route::get('/apps/forestry/google/oauth/callback', [GoogleBusinessProfileController::class, 'callback'])
        ->name('marketing.candle-cash.google-business.callback.legacy-callback');

    Route::middleware(['role:admin,marketing_manager'])
        ->prefix('birthdays')
        ->name('birthdays.')
        ->group(function () {
            Route::get('/', [BirthdayPagesController::class, 'customers'])->name('customers');
            Route::post('/customers/{marketingProfile}/issue-reward', [BirthdayPagesController::class, 'issueReward'])->name('customers.issue-reward');

            Route::get('/analytics', [BirthdayPagesController::class, 'analytics'])->name('analytics');
            Route::get('/campaigns', [BirthdayPagesController::class, 'campaigns'])->name('campaigns');
            Route::get('/rewards', [BirthdayPagesController::class, 'rewards'])->name('rewards');
            Route::post('/rewards/{issuance}/activate', [BirthdayPagesController::class, 'activateReward'])->name('rewards.activate');
            Route::post('/rewards/{issuance}/status', [BirthdayPagesController::class, 'updateRewardStatus'])->name('rewards.status');
            Route::get('/settings', [BirthdayPagesController::class, 'settings'])->name('settings');
            Route::post('/settings', [BirthdayPagesController::class, 'saveSettings'])->name('settings.save');

            Route::middleware(['tenant.access'])->group(function (): void {
                Route::post('/customers/import/preview', [BirthdayPagesController::class, 'previewImport'])->name('customers.import.preview');
                Route::post('/customers/import', [BirthdayPagesController::class, 'runImport'])->name('customers.import.run');
                Route::get('/activity', [BirthdayPagesController::class, 'activity'])->name('activity');
            });
        });

    Route::middleware(['role:admin,manager'])->group(function () {
        Route::get('/inventory', InventoryIndex::class)->name('inventory.index');
    });

    Route::middleware(['role:admin,manager'])->group(function () {
        Route::get('/markets', MarketsDirectoryIndex::class)->name('markets.browser.index');
        Route::get('/markets/market/{market:slug}', MarketsMarketHistoryShow::class)->name('markets.browser.market');
        Route::get('/markets/year/{year}', MarketsYearOverview::class)->name('markets.browser.year');
        Route::get('/markets/event/{event}', MarketsEventBrowserShow::class)->name('markets.browser.event');
        Route::get('/events', EventsIndex::class)->name('events.index');
        Route::get('/events/new', EventsCreate::class)->name('events.create');
        Route::get('/events/import', EventsImport::class)->name('events.import');
        Route::get('/events/import-market-box-plans', EventsImportMarketBoxPlans::class)->name('events.import-market-box-plans');
        Route::get('/events/browse', EventsBrowse::class)->name('events.browse');
        Route::get('/events/browse/{eventInstance}', EventsBrowseShow::class)->name('events.browse.show');
        Route::get('/events/{event}', EventsShow::class)->name('events.show');
        Route::get('/market-pour-lists', MarketPourLists::class)->name('markets.lists.index');
        Route::get('/market-pour-lists/new', MarketPourListBuilder::class)->name('markets.lists.create');
        Route::get('/market-pour-lists/{list}', MarketPourListShow::class)->name('markets.lists.show');
    });

    Route::middleware(['role:admin,manager,pouring'])->group(function () {
        Route::get('/pouring/requests', PourRequests::class)->name('pouring.requests');
    });

    // Workspace Guide / Wiki
    Route::middleware(['tenant.access'])->group(function (): void {
        Route::get('/wiki', [WikiController::class, 'index'])->name('wiki.index');
        Route::get('/wiki/categories', [WikiController::class, 'categories'])->name('wiki.categories');
        Route::get('/wiki/category/{slug}', [WikiController::class, 'category'])->name('wiki.category');
        Route::get('/wiki/wholesale-processes', [WikiController::class, 'wholesaleProcesses'])->name('wiki.wholesale-processes');
        Route::get('/wiki/article/{slug}', [WikiController::class, 'article'])->name('wiki.article');
        Route::get('/wiki/random', [WikiController::class, 'random'])->name('wiki.random');
        Route::middleware(['role:admin'])->prefix('wiki/admin')->name('wiki.admin.')->group(function () {
            Route::get('/article/create', [WikiAdminController::class, 'createArticle'])->name('article.create');
            Route::post('/article', [WikiAdminController::class, 'storeArticle'])->name('article.store');
            Route::get('/article/{slug}/edit', [WikiAdminController::class, 'editArticle'])->name('article.edit');
            Route::put('/article/{slug}', [WikiAdminController::class, 'updateArticle'])->name('article.update');
            Route::delete('/article/{slug}', [WikiAdminController::class, 'deleteArticle'])->name('article.delete');

            Route::get('/category/create', [WikiAdminController::class, 'createCategory'])->name('category.create');
            Route::post('/category', [WikiAdminController::class, 'storeCategory'])->name('category.store');
            Route::get('/category/{slug}/edit', [WikiAdminController::class, 'editCategory'])->name('category.edit');
            Route::put('/category/{slug}', [WikiAdminController::class, 'updateCategory'])->name('category.update');
            Route::delete('/category/{slug}', [WikiAdminController::class, 'deleteCategory'])->name('category.delete');
        });

        Route::get('/wiki/oil-blends', function () {
            abort_if(! app(WikiRepository::class)->article('oil-blends'), 404);
            $blends = Blend::query()
                ->with(['components.baseOil'])
                ->orderBy('name')
                ->get();

            return view('wiki.oil-blends', ['blends' => $blends]);
        })->name('wiki.oil-blends');

        Route::get('/wiki/wholesale-custom-scents', function () {
            abort_if(! app(WikiRepository::class)->article('wholesale-custom-scents'), 404);
            $records = WholesaleCustomScent::query()
                ->with('canonicalScent')
                ->orderBy('account_name')
                ->orderBy('custom_scent_name')
                ->get()
                ->groupBy('account_name');

            return view('wiki.wholesale-custom-scents', ['records' => $records]);
        })->name('wiki.wholesale-custom-scents');

        Route::get('/wiki/candle-club', function () {
            abort_if(! app(WikiRepository::class)->article('candle-club'), 404);
            $records = CandleClubScent::query()
                ->with('scent')
                ->orderByDesc('year')
                ->orderByDesc('month')
                ->get();

            return view('wiki.candle-club', ['records' => $records]);
        })->name('wiki.candle-club');
    });
});

if (app()->environment('local') && config('app.debug')) {
    Route::middleware(['auth', 'verified'])->prefix('debug/shopify')->group(function () {
        Route::get('/ping/{store}', function (string $store) {
            $config = ShopifyStores::find($store);
            if (! $config) {
                abort(404);
            }

            $client = new ShopifyClient($config['shop'], $config['token']);

            return response()->json($client->get('shop.json'));
        });

        Route::get('/import/{store}', function (string $store) {
            Artisan::call('shopify:import-orders', ['store' => $store]);

            return response()->json([
                'status' => 'ok',
                'output' => Artisan::output(),
            ]);
        });
    });
}

Route::get('/webhooks/instagram', [InstagramWebhookController::class, 'verify'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('instagram.webhooks.verify');
Route::post('/webhooks/instagram', [InstagramWebhookController::class, 'handle'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('instagram.webhooks.handle');

Route::prefix('webhooks/shopify')->group(function () {
    Route::post('/orders/create', [ShopifyWebhookController::class, 'ordersCreate'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.orders.create');
    Route::post('/orders/updated', [ShopifyWebhookController::class, 'ordersUpdated'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.orders.updated');
    Route::post('/orders/cancelled', [ShopifyWebhookController::class, 'ordersCancelled'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.orders.cancelled');
    Route::post('/refunds/create', [ShopifyWebhookController::class, 'refundsCreate'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.refunds.create');
    Route::post('/customers/create', [ShopifyWebhookController::class, 'customersCreate'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.customers.create');
    Route::post('/customers/update', [ShopifyWebhookController::class, 'customersUpdated'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.customers.update');
    Route::post('/customers/merge', [ShopifyWebhookController::class, 'customersMerge'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.customers.merge');
    Route::post('/subscription-contracts/create', [ShopifyWebhookController::class, 'subscriptionContractsCreate'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.subscription-contracts.create');
    Route::post('/subscription-contracts/update', [ShopifyWebhookController::class, 'subscriptionContractsUpdate'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.subscription-contracts.update');
    Route::post('/subscription-billing-attempts/success', [ShopifyWebhookController::class, 'subscriptionBillingAttemptsSuccess'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.subscription-billing-attempts.success');
    Route::post('/subscription-billing-attempts/failure', [ShopifyWebhookController::class, 'subscriptionBillingAttemptsFailure'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.subscription-billing-attempts.failure');
    Route::post('/customer-payment-methods/create', [ShopifyWebhookController::class, 'customerPaymentMethodsCreate'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.customer-payment-methods.create');
    Route::post('/customer-payment-methods/update', [ShopifyWebhookController::class, 'customerPaymentMethodsUpdate'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.customer-payment-methods.update');
    Route::post('/customer-payment-methods/revoke', [ShopifyWebhookController::class, 'customerPaymentMethodsRevoke'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.customer-payment-methods.revoke');
    Route::post('/customers/data-request', [ShopifyPrivacyWebhookController::class, 'customersDataRequest'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.customers.data-request');
    Route::post('/customers/redact', [ShopifyPrivacyWebhookController::class, 'customersRedact'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.customers.redact');
    Route::post('/shop/redact', [ShopifyPrivacyWebhookController::class, 'shopRedact'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('shopify.webhooks.shop.redact');
});

Route::get('/candle-club/vote/{poll}/{token}', [SubscriptionPublicController::class, 'showPoll'])
    ->middleware('throttle:120,1')
    ->name('subscriptions.public.poll');
Route::post('/candle-club/vote/{poll}/{token}/code', [SubscriptionPublicController::class, 'requestVoteCode'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:20,1')
    ->name('subscriptions.public.poll.code');
Route::post('/candle-club/vote/{poll}/{token}/vote', [SubscriptionPublicController::class, 'castVote'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:20,1')
    ->name('subscriptions.public.poll.vote');

Route::prefix('webhooks/twilio')->group(function () {
    Route::post('/status', [TwilioWebhookController::class, 'status'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('marketing.webhooks.twilio-status');
    Route::post('/inbound', [TwilioWebhookController::class, 'inbound'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('marketing.webhooks.twilio-inbound');
});

Route::prefix('webhooks/sendgrid')->group(function () {
    Route::post('/events', [SendGridWebhookController::class, 'events'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('marketing.webhooks.sendgrid-events');
    Route::post('/inbound', [SendGridInboundWebhookController::class, 'handle'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->name('marketing.webhooks.sendgrid-inbound');
});

Route::post('/webhooks/mailboxes/sendgrid', [MailboxInboundController::class, 'sendGrid'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->middleware('throttle:120,1')
    ->name('mail.webhooks.sendgrid');

Route::prefix('webhooks/sendgrid/website-inbox')
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->controller(\App\Http\Controllers\Marketing\SendGridWebsiteInboxWebhookController::class)
    ->group(function () {
        Route::post('/token', 'token')->middleware('throttle:20,1')->name('managed-website.webhooks.inbox.token');
        Route::post('/', 'receive')->middleware('throttle:120,1')->name('managed-website.webhooks.inbox.receive');
    });

Route::post('/webhooks/ses/events', [SesWebhookController::class, 'events'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('marketing.webhooks.ses-events');

Route::prefix('webhooks/stripe')->group(function () {
    Route::post('/events', [\App\Http\Controllers\Billing\StripeWebhookController::class, 'events'])
        ->withoutMiddleware([VerifyCsrfToken::class])
        ->middleware('throttle:60,1')
        ->name('billing.webhooks.stripe-events');
});

Route::prefix('marketing/consent')->name('marketing.consent.')->middleware('throttle:30,1')->group(function () {
    Route::get('/optin', [MarketingConsentCaptureController::class, 'showOptin'])->name('optin');
    Route::post('/optin', [MarketingConsentCaptureController::class, 'storeOptin'])->name('optin.store');
    Route::get('/verify', [MarketingConsentCaptureController::class, 'showVerify'])->name('verify');
    Route::post('/verify', [MarketingConsentCaptureController::class, 'storeVerify'])->name('verify.store');
});

Route::prefix('events/{eventSlug}')->name('marketing.public.events.')->middleware('throttle:30,1')->group(function () {
    Route::get('/optin', [MarketingPublicEventController::class, 'showOptin'])->name('optin');
    Route::post('/optin', [MarketingPublicEventController::class, 'storeOptin'])->name('optin.store');
    Route::get('/rewards', [MarketingPublicEventController::class, 'showEventRewards'])->name('rewards');
});
Route::get('/rewards/lookup', [MarketingPublicEventController::class, 'rewardsLookup'])
    ->middleware('throttle:30,1')
    ->name('marketing.public.rewards-lookup');
Route::post('/rewards/lookup/redeem', [MarketingPublicEventController::class, 'redeemRewardsLookup'])
    ->middleware('throttle:30,1')
    ->name('marketing.public.rewards-redeem');
Route::get('/account/rewards', [MarketingPublicEventController::class, 'rewardsLookup'])
    ->middleware('throttle:30,1')
    ->name('marketing.public.account-rewards');
Route::post('/account/rewards/redeem', [MarketingPublicEventController::class, 'redeemRewardsLookup'])
    ->middleware('throttle:30,1')
    ->name('marketing.public.account-rewards.redeem');
Route::get('/marketing/consent/confirm', [MarketingPublicEventController::class, 'showConsentConfirm'])
    ->middleware('throttle:30,1')
    ->name('marketing.public.consent-confirm');
Route::get('/share/wishlist/{token}', [MarketingWishlistShareController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('marketing.public.wishlist-share');

Route::get('/share/scent-personality/{token}/image.png', [MarketingPublicEventController::class, 'showScentPersonalityShareImage'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->middleware('throttle:60,1')
    ->name('marketing.public.scent-personality-share.image');
Route::get('/share/scent-personality/{token}', [MarketingPublicEventController::class, 'showScentPersonalityShare'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->middleware('throttle:60,1')
    ->name('marketing.public.scent-personality-share');
Route::get('/share/scent-personality/{token}/quiz', [MarketingPublicEventController::class, 'showScentPersonalityShareQuiz'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->middleware('throttle:60,1')
    ->name('marketing.public.scent-personality-share.quiz');
Route::post('/share/scent-personality/{token}/quiz', [MarketingPublicEventController::class, 'submitScentPersonalityShareQuiz'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->middleware('throttle:60,1')
    ->name('marketing.public.scent-personality-share.submit');
Route::post('/share/scent-personality/{token}/events', [MarketingPublicEventController::class, 'storeScentPersonalityShareEvent'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->middleware('throttle:120,1')
    ->name('marketing.public.scent-personality-share.event');
Route::get('/share/scent-personality/{token}/products/{handle}', [MarketingPublicEventController::class, 'redirectScentPersonalityShareProduct'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->where('handle', '[A-Za-z0-9\-_]+')
    ->middleware('throttle:120,1')
    ->name('marketing.public.scent-personality-share.product');
Route::get('/share/scent-personality/{token}/products/{handle}/add-to-cart', [MarketingPublicEventController::class, 'addScentPersonalityShareProductToCart'])
    ->where('token', '[A-Za-z0-9]{20,80}')
    ->where('handle', '[A-Za-z0-9\-_]+')
    ->middleware('throttle:120,1')
    ->name('marketing.public.scent-personality-share.add-to-cart');
Route::get('/share/product/{handle}', [MarketingPublicEventController::class, 'showProductShare'])
    ->where('handle', '[A-Za-z0-9\-_]+')
    ->middleware('throttle:60,1')
    ->name('marketing.public.product-share');

Route::prefix('shopify/marketing')
    ->name('marketing.shopify.')
    ->middleware(['marketing.storefront.verify', 'throttle:120,1'])
    ->group(function () {
        Route::get('/account', [MarketingPublicEventController::class, 'customerDashboard'])->name('account');
        Route::get('/rewards/show-code', [\App\Http\Controllers\PosStorefrontRewardsController::class, 'show'])->name('rewards.show-code');
        Route::post('/rewards/show-code', [\App\Http\Controllers\PosStorefrontRewardsController::class, 'act'])->withoutMiddleware([VerifyCsrfToken::class])->name('rewards.show-code.issue');
        Route::post('/message', [MarketingPublicEventController::class, 'sendCustomerMessage'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('message');
        Route::post('/scent-quiz/results', [MarketingPublicEventController::class, 'saveCustomerScentQuizResult'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('scent-quiz.submit');
        Route::post('/social-share/started', [MarketingPublicEventController::class, 'socialShareStarted'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('social-share.started');
        Route::post('/social-share/claim', [MarketingPublicEventController::class, 'socialShareClaim'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('social-share.claim');
        Route::get('/rewards/balance', [MarketingShopifyIntegrationController::class, 'rewardBalance'])->name('rewards.balance');
        Route::get('/rewards/available', [MarketingShopifyIntegrationController::class, 'availableRewards'])->name('rewards.available');
        Route::get('/rewards/history', [MarketingShopifyIntegrationController::class, 'rewardHistory'])->name('rewards.history');
        Route::get('/customer/status', [MarketingShopifyIntegrationController::class, 'customerStatus'])->name('customer.status');
        Route::get('/health', [MarketingShopifyIntegrationController::class, 'proxyHealth'])->name('health');
        Route::get('/stockists', [\App\Http\Controllers\StockistLocatorController::class, 'storefront'])->name('stockists');
        Route::get('/stockists/assets/{file}', [\App\Http\Controllers\StockistLocatorController::class, 'asset'])->where('file', '[A-Za-z0-9_.-]+')->name('stockists.assets');
        Route::get('/product-options', [ShopifyProductOptionsController::class, 'storefront'])->name('product-options');
        Route::get('/feedback', [ModernForestryAppFeedbackController::class, 'index'])->name('feedback');
        Route::post('/feedback', [ModernForestryAppFeedbackController::class, 'store'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->middleware('throttle:20,1')
            ->name('feedback.store');
        Route::get('/feedback/{ticket}', [ModernForestryAppFeedbackController::class, 'show'])->name('feedback.show');
        Route::post('/feedback/{ticket}/comments', [ModernForestryAppFeedbackController::class, 'comment'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->middleware('throttle:20,1')
            ->name('feedback.comments.store');
        Route::post('/feedback/{ticket}/vote', [ModernForestryAppFeedbackController::class, 'vote'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->middleware('throttle:40,1')
            ->name('feedback.vote');
        Route::post('/rewards/redeem', [MarketingShopifyIntegrationController::class, 'requestRedemption'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.redeem');
        Route::post('/rewards/event', [MarketingShopifyIntegrationController::class, 'logRewardEvent'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.event');
        Route::get('/consent/status', [MarketingShopifyIntegrationController::class, 'consentStatus'])->name('consent.status');
        Route::post('/consent/request', [MarketingShopifyIntegrationController::class, 'requestConsentOptin'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('consent.request');
        Route::post('/consent/optin', [MarketingShopifyIntegrationController::class, 'requestConsentOptin'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('consent.optin');
        Route::post('/consent/confirm', [MarketingShopifyIntegrationController::class, 'confirmConsentOptin'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('consent.confirm');
        Route::post('/wholesale/application', [PlatformAccessRequestController::class, 'storeForWholesaleStorefront'])
            ->withoutMiddleware(['marketing.storefront.verify', VerifyCsrfToken::class])
            ->name('wholesale.application');
        Route::get('/birthday/status', [MarketingShopifyIntegrationController::class, 'birthdayStatus'])->name('birthday.status');
        Route::post('/birthday/capture', [MarketingShopifyIntegrationController::class, 'captureBirthday'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('birthday.capture');
        Route::post('/birthday/claim', [MarketingShopifyIntegrationController::class, 'claimBirthdayReward'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('birthday.claim');
        Route::get('/candle-cash/status', [MarketingShopifyIntegrationController::class, 'candleCashStatus'])->name('candle-cash.status');
        Route::get('/candle-club/poll', [SubscriptionStorefrontController::class, 'poll'])->name('candle-club.poll');
        Route::post('/candle-club/vote/code', [SubscriptionStorefrontController::class, 'requestVoteCode'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('candle-club.vote.code');
        Route::post('/candle-club/vote', [SubscriptionStorefrontController::class, 'castVote'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('candle-club.vote');
        Route::post('/candle-cash/tasks/submit', [MarketingShopifyIntegrationController::class, 'submitCandleCashTask'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('candle-cash.tasks.submit');
        Route::get('/wishlist/status', [MarketingShopifyIntegrationController::class, 'wishlistStatus'])->name('wishlist.status');
        Route::post('/wishlist/add', [MarketingShopifyIntegrationController::class, 'addWishlistItem'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wishlist.add');
        Route::post('/wishlist/lists/create', [MarketingShopifyIntegrationController::class, 'createWishlistList'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wishlist.lists.create');
        Route::post('/wishlist/share', [MarketingShopifyIntegrationController::class, 'shareWishlistList'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wishlist.share');
        Route::post('/wishlist/remove', [MarketingShopifyIntegrationController::class, 'removeWishlistItem'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wishlist.remove');
        Route::post('/funnel/event', [MarketingShopifyIntegrationController::class, 'logFunnelEvent'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('funnel.event');
        Route::get('/product-reviews/status', [MarketingShopifyIntegrationController::class, 'productReviewStatus'])->name('product-reviews.status');
        Route::get('/product-reviews/sitewide', [MarketingShopifyIntegrationController::class, 'sitewideReviewStatus'])->name('product-reviews.sitewide');
        Route::post('/product-reviews/submit', [MarketingShopifyIntegrationController::class, 'submitProductReview'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('product-reviews.submit');
        Route::post('/google-business/review/start', [MarketingShopifyIntegrationController::class, 'startGoogleBusinessReview'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('google-business.review.start');
    });

Route::prefix('shopify/marketing/v1')
    ->name('marketing.shopify.v1.')
    ->middleware(['marketing.storefront.verify', 'throttle:120,1'])
    ->group(function () {
        Route::get('/account', [MarketingPublicEventController::class, 'customerDashboard'])->name('account');
        Route::get('/rewards/show-code', [\App\Http\Controllers\PosStorefrontRewardsController::class, 'show'])->name('rewards.show-code');
        Route::post('/rewards/show-code', [\App\Http\Controllers\PosStorefrontRewardsController::class, 'act'])->withoutMiddleware([VerifyCsrfToken::class])->name('rewards.show-code.issue');
        Route::post('/message', [MarketingPublicEventController::class, 'sendCustomerMessage'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('message');
        Route::post('/scent-quiz/results', [MarketingPublicEventController::class, 'saveCustomerScentQuizResult'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('scent-quiz.submit');
        Route::post('/social-share/started', [MarketingPublicEventController::class, 'socialShareStarted'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('social-share.started');
        Route::post('/social-share/claim', [MarketingPublicEventController::class, 'socialShareClaim'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('social-share.claim');
        Route::get('/rewards/balance', [MarketingShopifyIntegrationController::class, 'rewardBalance'])->name('rewards.balance');
        Route::get('/rewards/available', [MarketingShopifyIntegrationController::class, 'availableRewards'])->name('rewards.available');
        Route::get('/rewards/history', [MarketingShopifyIntegrationController::class, 'rewardHistory'])->name('rewards.history');
        Route::get('/customer/status', [MarketingShopifyIntegrationController::class, 'customerStatus'])->name('customer.status');
        Route::get('/health', [MarketingShopifyIntegrationController::class, 'proxyHealth'])->name('health');
        Route::get('/stockists', [\App\Http\Controllers\StockistLocatorController::class, 'storefront'])->name('stockists');
        Route::get('/stockists/assets/{file}', [\App\Http\Controllers\StockistLocatorController::class, 'asset'])->where('file', '[A-Za-z0-9_.-]+')->name('stockists.assets');
        Route::get('/product-options', [ShopifyProductOptionsController::class, 'storefront'])->name('product-options');
        Route::get('/feedback', [ModernForestryAppFeedbackController::class, 'index'])->name('feedback');
        Route::post('/feedback', [ModernForestryAppFeedbackController::class, 'store'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->middleware('throttle:20,1')
            ->name('feedback.store');
        Route::get('/feedback/{ticket}', [ModernForestryAppFeedbackController::class, 'show'])->name('feedback.show');
        Route::post('/feedback/{ticket}/comments', [ModernForestryAppFeedbackController::class, 'comment'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->middleware('throttle:20,1')
            ->name('feedback.comments.store');
        Route::post('/feedback/{ticket}/vote', [ModernForestryAppFeedbackController::class, 'vote'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->middleware('throttle:40,1')
            ->name('feedback.vote');
        Route::post('/rewards/redeem', [MarketingShopifyIntegrationController::class, 'requestRedemption'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.redeem');
        Route::post('/rewards/event', [MarketingShopifyIntegrationController::class, 'logRewardEvent'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.event');
        Route::get('/consent/status', [MarketingShopifyIntegrationController::class, 'consentStatus'])->name('consent.status');
        Route::post('/consent/request', [MarketingShopifyIntegrationController::class, 'requestConsentOptin'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('consent.request');
        Route::post('/consent/optin', [MarketingShopifyIntegrationController::class, 'requestConsentOptin'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('consent.optin');
        Route::post('/consent/confirm', [MarketingShopifyIntegrationController::class, 'confirmConsentOptin'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('consent.confirm');
        Route::post('/wholesale/application', [PlatformAccessRequestController::class, 'storeForWholesaleStorefront'])
            ->withoutMiddleware(['marketing.storefront.verify', VerifyCsrfToken::class])
            ->name('wholesale.application');
        Route::get('/birthday/status', [MarketingShopifyIntegrationController::class, 'birthdayStatus'])->name('birthday.status');
        Route::post('/birthday/capture', [MarketingShopifyIntegrationController::class, 'captureBirthday'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('birthday.capture');
        Route::post('/birthday/claim', [MarketingShopifyIntegrationController::class, 'claimBirthdayReward'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('birthday.claim');
        Route::get('/candle-cash/status', [MarketingShopifyIntegrationController::class, 'candleCashStatus'])->name('candle-cash.status');
        Route::get('/candle-club/poll', [SubscriptionStorefrontController::class, 'poll'])->name('candle-club.poll');
        Route::post('/candle-club/vote/code', [SubscriptionStorefrontController::class, 'requestVoteCode'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('candle-club.vote.code');
        Route::post('/candle-club/vote', [SubscriptionStorefrontController::class, 'castVote'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('candle-club.vote');
        Route::post('/candle-cash/tasks/submit', [MarketingShopifyIntegrationController::class, 'submitCandleCashTask'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('candle-cash.tasks.submit');
        Route::get('/wishlist/status', [MarketingShopifyIntegrationController::class, 'wishlistStatus'])->name('wishlist.status');
        Route::post('/wishlist/add', [MarketingShopifyIntegrationController::class, 'addWishlistItem'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wishlist.add');
        Route::post('/wishlist/lists/create', [MarketingShopifyIntegrationController::class, 'createWishlistList'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wishlist.lists.create');
        Route::post('/wishlist/share', [MarketingShopifyIntegrationController::class, 'shareWishlistList'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wishlist.share');
        Route::post('/wishlist/remove', [MarketingShopifyIntegrationController::class, 'removeWishlistItem'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wishlist.remove');
        Route::post('/funnel/event', [MarketingShopifyIntegrationController::class, 'logFunnelEvent'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('funnel.event');
        Route::get('/product-reviews/status', [MarketingShopifyIntegrationController::class, 'productReviewStatus'])->name('product-reviews.status');
        Route::get('/product-reviews/sitewide', [MarketingShopifyIntegrationController::class, 'sitewideReviewStatus'])->name('product-reviews.sitewide');
        Route::post('/product-reviews/submit', [MarketingShopifyIntegrationController::class, 'submitProductReview'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('product-reviews.submit');
        Route::post('/google-business/review/start', [MarketingShopifyIntegrationController::class, 'startGoogleBusinessReview'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('google-business.review.start');
    });

Route::match(['POST', 'OPTIONS'], '/shopify/wholesale/order-note', [\App\Http\Controllers\Wholesale\WholesaleOrderNoteController::class, 'handle'])->middleware('throttle:20,1')->withoutMiddleware([VerifyCsrfToken::class]);

Route::prefix('shopify/marketing/v1/wholesale/labels')->middleware('throttle:60,1')->withoutMiddleware([VerifyCsrfToken::class])->group(function () {
    Route::get('/', [\App\Http\Controllers\Wholesale\WholesaleLabelStorefrontController::class, 'index']);
    Route::post('/uploads', [\App\Http\Controllers\Wholesale\WholesaleLabelStorefrontController::class, 'upload'])->middleware('throttle:10,1');
    Route::post('/requests', [\App\Http\Controllers\Wholesale\WholesaleLabelStorefrontController::class, 'prepare']);
    Route::get('/revisions/{revision}', [\App\Http\Controllers\Wholesale\WholesaleLabelStorefrontController::class, 'revisionStatus'])->whereUuid('revision');
    Route::get('/requests/{receipt}', [\App\Http\Controllers\Wholesale\WholesaleLabelStorefrontController::class, 'requestStatus'])->whereUuid('receipt');
    Route::get('/assets/{revision}/{kind}', [\App\Http\Controllers\Wholesale\WholesaleLabelStorefrontController::class, 'asset'])->whereUuid('revision');
});

Route::get('/wholesale/gmail/start/{stateId}', [\App\Http\Controllers\Wholesale\WholesaleGmailController::class, 'launch'])->whereUuid('stateId')->middleware('throttle:20,1');
Route::get('/wholesale/gmail/callback', [\App\Http\Controllers\Wholesale\WholesaleGmailController::class, 'callback'])->middleware('throttle:20,1');

Route::prefix('shopify')->middleware(['web', 'shopify.embedded.surface'])->group(function () {
    Route::get('/app/wholesale/labels', [\App\Http\Controllers\Wholesale\WholesaleLabelAdminController::class, 'index'])->name('shopify.app.wholesale.labels');
    Route::post('/app/wholesale/labels/import', [\App\Http\Controllers\Wholesale\WholesaleLabelAdminController::class, 'import'])->withoutMiddleware([VerifyCsrfToken::class])->name('shopify.app.wholesale.labels.import');
    Route::post('/app/wholesale/labels/{revision}', [\App\Http\Controllers\Wholesale\WholesaleLabelAdminController::class, 'action'])->whereUuid('revision')->withoutMiddleware([VerifyCsrfToken::class])->name('shopify.app.wholesale.labels.action');
    Route::get('/app/wholesale/labels/{revision}/{kind}', [\App\Http\Controllers\Wholesale\WholesaleLabelAdminController::class, 'asset'])->whereUuid('revision')->name('shopify.app.wholesale.labels.asset');

    Route::get('/app', [ShopifyEmbeddedAppController::class, 'show'])->name('shopify.app');
    Route::get('/app/wholesale', [ShopifyEmbeddedAppController::class, 'showWholesale'])->name('shopify.app.wholesale');
    Route::get('/app/wholesale/applications', [ShopifyEmbeddedAppController::class, 'showWholesaleApplications'])
        ->name('shopify.app.wholesale.applications');
    Route::get('/app/wholesale/customers', [ShopifyEmbeddedAppController::class, 'showWholesaleCustomers'])
        ->name('shopify.app.wholesale.customers');
    Route::get('/app/wholesale/customers/{accountKey}', [ShopifyEmbeddedAppController::class, 'showWholesaleCustomer'])
        ->where('accountKey', '[a-f0-9]{64}')
        ->name('shopify.app.wholesale.customers.show');
    Route::get('/app/wholesale/customers/{accountKey}/outreach', [ShopifyEmbeddedAppController::class, 'showWholesaleOutreach'])
        ->where('accountKey', '[a-f0-9]{64}')
        ->name('shopify.app.wholesale.customers.outreach');
    Route::prefix('/app/wholesale/gmail')->middleware('throttle:20,1')->withoutMiddleware([VerifyCsrfToken::class])->group(function () {
        Route::post('/status', [\App\Http\Controllers\Wholesale\WholesaleGmailController::class, 'status'])->name('shopify.app.wholesale.gmail.status');
        Route::post('/connect', [\App\Http\Controllers\Wholesale\WholesaleGmailController::class, 'connect'])->name('shopify.app.wholesale.gmail.connect');
        Route::post('/disconnect', [\App\Http\Controllers\Wholesale\WholesaleGmailController::class, 'disconnect'])->name('shopify.app.wholesale.gmail.disconnect');
        Route::post('/review/{accountKey}', [\App\Http\Controllers\Wholesale\WholesaleGmailController::class, 'review'])->where('accountKey', '[a-f0-9]{64}')->name('shopify.app.wholesale.gmail.review');
        Route::post('/test/{reviewId}', [\App\Http\Controllers\Wholesale\WholesaleGmailController::class, 'test'])->whereUuid('reviewId')->name('shopify.app.wholesale.gmail.test');
        Route::post('/send/{reviewId}', [\App\Http\Controllers\Wholesale\WholesaleGmailController::class, 'send'])->whereUuid('reviewId')->name('shopify.app.wholesale.gmail.send');
    });
    Route::get('/app/wholesale/orders', [ShopifyEmbeddedAppController::class, 'showWholesaleOrders'])
        ->name('shopify.app.wholesale.orders');
    Route::get('/app/wholesale/suggestions', [ShopifyEmbeddedAppController::class, 'showWholesaleSuggestions'])
        ->name('shopify.app.wholesale.suggestions');
    Route::post('/app/wholesale/suggestions/{suggestionPublicId}/decide', [ShopifyEmbeddedAppController::class, 'decideWholesaleSuggestion'])
        ->whereUuid('suggestionPublicId')
        ->name('shopify.app.wholesale.suggestions.decide');
    Route::get('/app/wholesale/follow-ups', [ShopifyEmbeddedAppController::class, 'showWholesaleFollowUps'])
        ->name('shopify.app.wholesale.follow-ups');
    Route::post('/app/wholesale/follow-ups/{followUpPublicId}', [ShopifyEmbeddedAppController::class, 'updateWholesaleFollowUp'])
        ->whereUuid('followUpPublicId')
        ->name('shopify.app.wholesale.follow-ups.update');
    Route::get('/app/wholesale/prospects', [ShopifyEmbeddedAppController::class, 'showWholesaleProspects'])
        ->name('shopify.app.wholesale.prospects');
    Route::get('/app/wholesale/prospects/discover', [ShopifyEmbeddedAppController::class, 'showWholesaleProspectDiscovery'])
        ->name('shopify.app.wholesale.prospects.discover');
    Route::post('/app/wholesale/prospects/discover', [ShopifyEmbeddedAppController::class, 'runWholesaleProspectDiscovery'])
        ->name('shopify.app.wholesale.prospects.run');
    Route::get('/app/wholesale/prospects/{prospectPublicId}', [ShopifyEmbeddedAppController::class, 'showWholesaleProspect'])
        ->whereUuid('prospectPublicId')
        ->name('shopify.app.wholesale.prospects.show');
    Route::post('/app/wholesale/prospects/{prospectPublicId}/action', [ShopifyEmbeddedAppController::class, 'updateWholesaleProspect'])
        ->whereUuid('prospectPublicId')
        ->name('shopify.app.wholesale.prospects.action');
    Route::get('/app/wholesale/applications/{accessRequest}', [ShopifyEmbeddedAppController::class, 'showWholesaleApplication'])
        ->name('shopify.app.wholesale.applications.show');
    Route::post('/app/wholesale/applications/{accessRequest}/approve', [ShopifyEmbeddedAppController::class, 'approveWholesaleApplication'])
        ->name('shopify.app.wholesale.applications.approve');
    Route::post('/app/wholesale/applications/{accessRequest}/reject', [ShopifyEmbeddedAppController::class, 'rejectWholesaleApplication'])
        ->name('shopify.app.wholesale.applications.reject');
    Route::get('/app/wholesale/messaging', [WholesaleEmailMessengerController::class, 'show'])
        ->name('shopify.app.wholesale.messaging');
    Route::post('/app/wholesale/applications/{accessRequest}/resend-activation', [ShopifyEmbeddedAppController::class, 'resendWholesaleApplicationActivation'])
        ->name('shopify.app.wholesale.applications.resend-activation');
    Route::get('/app/start', [ShopifyEmbeddedAppController::class, 'startHere'])->name('shopify.app.start');
    Route::get('/app/plans', [ShopifyEmbeddedAppController::class, 'plansAndAddons'])->name('shopify.app.plans');
    Route::get('/app/store', [ShopifyEmbeddedAppController::class, 'moduleStore'])->name('shopify.app.store');
    Route::get('/app/store/modules/wholesale_operations/setup', [ShopifyEmbeddedAppController::class, 'wholesaleModuleSetup'])->name('shopify.app.store.wholesale.setup');
    Route::post('/app/store/modules/wholesale_operations/setup', [ShopifyEmbeddedAppController::class, 'configureWholesaleModule'])->name('shopify.app.store.wholesale.configure');
    Route::post('/app/store/modules/{moduleKey}/activate', [ShopifyEmbeddedAppController::class, 'activateModule'])->name('shopify.app.store.activate');
    Route::post('/app/store/modules/{moduleKey}/request', [ShopifyEmbeddedAppController::class, 'requestModuleAccess'])->name('shopify.app.store.request');
    Route::get('/app/integrations', [ShopifyEmbeddedAppController::class, 'integrations'])->name('shopify.app.integrations');
    Route::get('/app/product-options', [ShopifyProductOptionsController::class, 'show'])->name('shopify.app.product-options');
    Route::get('/app/subscriptions', [ShopifyEmbeddedSubscriptionsController::class, 'show'])->name('shopify.app.subscriptions');
    Route::get('/app/rewards', [ShopifyEmbeddedRewardsController::class, 'index'])->name('shopify.app.rewards');
    Route::get('/app/rewards/earn', [ShopifyEmbeddedRewardsController::class, 'earn'])->name('shopify.app.rewards.earn');
    Route::get('/app/rewards/redeem', [ShopifyEmbeddedRewardsController::class, 'redeem'])->name('shopify.app.rewards.redeem');
    Route::get('/app/rewards/referrals', [ShopifyEmbeddedRewardsController::class, 'referrals'])->name('shopify.app.rewards.referrals');
    Route::get('/app/rewards/birthdays', [ShopifyEmbeddedRewardsController::class, 'birthdays'])->name('shopify.app.rewards.birthdays');
    Route::get('/app/rewards/birthdays/email', [BirthdayEmailComposerController::class, 'show'])->name('shopify.app.rewards.birthdays.email');
    Route::get('/app/rewards/vip', [ShopifyEmbeddedRewardsController::class, 'vip'])->name('shopify.app.rewards.vip');
    Route::get('/app/rewards/notifications', [ShopifyEmbeddedRewardsController::class, 'notifications'])->name('shopify.app.rewards.notifications');
    Route::get('/app/customers', [ShopifyEmbeddedCustomersController::class, 'manage'])->name('shopify.app.customers');
    Route::get('/app/customers/manage', [ShopifyEmbeddedCustomersController::class, 'manage'])->name('shopify.app.customers.manage');
    Route::get('/app/customers/segments', [ShopifyEmbeddedCustomersController::class, 'segments'])->name('shopify.app.customers.segments');
    Route::post('/app/customers/segments/scent-audiences/segment', [ShopifyEmbeddedCustomersController::class, 'createScentAudienceSegment'])
        ->name('shopify.app.customers.segments.scent-audiences.segment');
    Route::post('/app/customers/segments/scent-audiences/campaign', [ShopifyEmbeddedCustomersController::class, 'createScentAudienceCampaign'])
        ->name('shopify.app.customers.segments.scent-audiences.campaign');
    Route::get('/app/customers/activity', [ShopifyEmbeddedCustomersController::class, 'activity'])->name('shopify.app.customers.activity');
    Route::get('/app/customers/imports', [ShopifyEmbeddedCustomersController::class, 'imports'])->name('shopify.app.customers.imports');
    Route::get('/app/customers/questions', [ShopifyEmbeddedCustomersController::class, 'redirectLegacyToImports'])->name('shopify.app.customers.questions');
    Route::get('/app/customers/manage/{marketingProfile}', [ShopifyEmbeddedCustomersController::class, 'detail'])->name('shopify.app.customers.detail');
    Route::get('/app/assistant', [ShopifyEmbeddedAiAssistantController::class, 'start'])->name('shopify.app.assistant.start');
    Route::get('/app/assistant/opportunities', [ShopifyEmbeddedAiAssistantController::class, 'opportunities'])->name('shopify.app.assistant.opportunities');
    Route::get('/app/assistant/drafts', [ShopifyEmbeddedAiAssistantController::class, 'drafts'])->name('shopify.app.assistant.drafts');
    Route::post('/app/assistant/drafts/create', [ShopifyEmbeddedAiAssistantController::class, 'createDraftFromRecommendation'])->name('shopify.app.assistant.drafts.create');
    Route::post('/app/assistant/drafts/{campaign}/update', [ShopifyEmbeddedAiAssistantController::class, 'updateDraftCampaign'])->name('shopify.app.assistant.drafts.update');
    Route::get('/app/assistant/setup', [ShopifyEmbeddedAiAssistantController::class, 'setup'])->name('shopify.app.assistant.setup');
    Route::get('/app/assistant/activity', [ShopifyEmbeddedAiAssistantController::class, 'activity'])->name('shopify.app.assistant.activity');
    Route::get('/app/messaging', [ShopifyEmbeddedMessagingController::class, 'show'])->name('shopify.app.messaging');
    Route::get('/app/messaging/setup', [ShopifyEmbeddedMessagingController::class, 'setup'])->name('shopify.app.messaging.setup');
    Route::get('/app/messaging/analytics', [ShopifyEmbeddedMessagingController::class, 'analytics'])->name('shopify.app.messaging.analytics');
    Route::get('/app/reporting/marketing-results', [ShopifyEmbeddedMessagingController::class, 'marketingResults'])->name('shopify.app.reporting.marketing-results');
    Route::get('/app/reporting/sales-tax', [ShopifyEmbeddedSalesTaxReportsController::class, 'show'])->name('shopify.app.reporting.sales-tax');
    Route::get('/app/messaging/responses', [ShopifyEmbeddedMessagingController::class, 'responses'])->name('shopify.app.messaging.responses');
    Route::get('/app/messaging/app-messages', [ShopifyEmbeddedMessagingController::class, 'appMessages'])->name('shopify.app.messaging.app-messages');
    Route::get('/app/development-notes', [ShopifyEmbeddedDevelopmentNotesController::class, 'show'])->name('shopify.app.development-notes');
    Route::get('/app/edit', [ShopifyEmbeddedSettingsController::class, 'editApp'])->name('shopify.app.edit');
    Route::get('/app/stockists', [\App\Http\Controllers\StockistLocatorController::class, 'index'])->name('shopify.app.stockists');
    Route::get('/app/settings', [ShopifyEmbeddedSettingsController::class, 'show'])->name('shopify.app.settings');
    Route::get('/app/fundraising', [ShopifyEmbeddedFundraisingController::class, 'show'])->name('shopify.app.fundraising');
    Route::prefix('app/api')->name('shopify.app.api.')->group(function () {
        Route::get('/stockists', [\App\Http\Controllers\StockistLocatorController::class, 'data'])->name('stockists.data');
        Route::post('/stockists/locations', [\App\Http\Controllers\StockistLocatorController::class, 'save'])->withoutMiddleware([VerifyCsrfToken::class])->name('stockists.create');
        Route::patch('/stockists/locations/{location}', [\App\Http\Controllers\StockistLocatorController::class, 'save'])->whereNumber('location')->withoutMiddleware([VerifyCsrfToken::class])->name('stockists.update');
        Route::post('/stockists/publish', [\App\Http\Controllers\StockistLocatorController::class, 'publish'])->withoutMiddleware([VerifyCsrfToken::class])->name('stockists.publish');
        Route::post('/stockists/maps-key', [\App\Http\Controllers\StockistLocatorController::class, 'configureKey'])->withoutMiddleware([VerifyCsrfToken::class])->name('stockists.maps-key');
        Route::get('/dashboard', [ShopifyEmbeddedAppController::class, 'data'])->name('dashboard');
        Route::get('/dashboard-lite', [ShopifyEmbeddedAppController::class, 'liteData'])->name('dashboard-lite');
        Route::get('/search', [ShopifyEmbeddedAppController::class, 'search'])->name('search');
        Route::post('/product-options/rulesets', [ShopifyProductOptionsController::class, 'createRuleset'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('product-options.rulesets.create');
        Route::patch('/product-options/rulesets/{ruleset}', [ShopifyProductOptionsController::class, 'updateRuleset'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('product-options.rulesets.update');
        Route::delete('/product-options/rulesets/{ruleset}', [ShopifyProductOptionsController::class, 'deleteRuleset'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('product-options.rulesets.delete');
        Route::post('/dashboard/candle-cash-reminders', [ShopifyEmbeddedAppController::class, 'sendCandleCashEarnedReminders'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('dashboard.candle-cash-reminders');
        Route::patch('/subscriptions/candle-club/settings', [ShopifyEmbeddedSubscriptionsController::class, 'updateSettings'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('subscriptions.settings.update');
        Route::post('/subscriptions/migration/dry-run', [ShopifyEmbeddedSubscriptionsController::class, 'startMigrationDryRun'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('subscriptions.migration.dry-run');
        Route::post('/subscriptions/migration/approve-cutover', [ShopifyEmbeddedSubscriptionsController::class, 'approveCutover'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('subscriptions.migration.approve-cutover');
        Route::post('/subscriptions/contracts/{contract}/actions', [ShopifyEmbeddedSubscriptionsController::class, 'action'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('subscriptions.contracts.action');
        Route::post('/subscriptions/candle-club/feedback/{feedback}/export', [ShopifyEmbeddedSubscriptionsController::class, 'exportFeedback'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('subscriptions.candle-club.feedback.export');
        Route::get('/rewards', [ShopifyEmbeddedRewardsController::class, 'data'])->name('rewards');
        Route::get('/rewards/policy', [ShopifyEmbeddedRewardsController::class, 'policy'])
            ->name('rewards.policy');
        Route::patch('/rewards/policy', [ShopifyEmbeddedRewardsController::class, 'updatePolicy'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.policy.update');
        Route::post('/rewards/policy/review', [ShopifyEmbeddedRewardsController::class, 'reviewPolicy'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.policy.review');
        Route::post('/rewards/policy/defaults/alpha', [ShopifyEmbeddedRewardsController::class, 'applyAlphaDefaults'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.policy.defaults.alpha');
        Route::match(['GET', 'POST'], '/rewards/policy/reminders/explain', [ShopifyEmbeddedRewardsController::class, 'explainReminder'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.policy.reminders.explain');
        Route::get('/rewards/policy/reminders/customer-history', [ShopifyEmbeddedRewardsController::class, 'reminderCustomerHistory'])
            ->name('rewards.policy.reminders.customer-history');
        Route::post('/rewards/policy/reminders/requeue', [ShopifyEmbeddedRewardsController::class, 'requeueReminder'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.policy.reminders.requeue');
        Route::post('/rewards/policy/reminders/skip', [ShopifyEmbeddedRewardsController::class, 'skipReminder'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.policy.reminders.skip');
        Route::get('/rewards/policy/exports/{type}', [ShopifyEmbeddedRewardsController::class, 'exportRewardsData'])
            ->name('rewards.policy.exports');
        Route::get('/rewards/birthdays/analytics', [ShopifyEmbeddedRewardsController::class, 'birthdayAnalytics'])
            ->name('rewards.birthdays.analytics');
        Route::get('/rewards/birthdays/analytics/export', [ShopifyEmbeddedRewardsController::class, 'birthdayAnalyticsExport'])
            ->name('rewards.birthdays.analytics.export');
        Route::patch('/rewards/earn/{task}', [ShopifyEmbeddedRewardsController::class, 'updateEarnRule'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.earn.update');
        Route::patch('/rewards/redeem/{reward}', [ShopifyEmbeddedRewardsController::class, 'updateRedeemRule'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.redeem.update');
        Route::patch('/customers/manage/{marketingProfile}/identity', [ShopifyEmbeddedCustomersController::class, 'updateJson'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('customers.update');
        Route::get('/customers/manage/{marketingProfile}/sections', [ShopifyEmbeddedCustomersController::class, 'detailSectionsJson'])
            ->name('customers.detail-sections');
        Route::post('/customers/manage/{marketingProfile}/consent', [ShopifyEmbeddedCustomersController::class, 'updateConsentJson'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('customers.update-consent');
        Route::post('/customers/manage/{marketingProfile}/candle-cash', [ShopifyEmbeddedCustomersController::class, 'adjustCandleCashJson'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('customers.candle-cash.adjust');
        Route::post('/customers/manage/{marketingProfile}/message', [ShopifyEmbeddedCustomersController::class, 'sendMessageJson'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('customers.message');
        Route::post('/customers/manage/{marketingProfile}/candle-cash/send', [ShopifyEmbeddedCustomersController::class, 'sendCandleCashJson'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('customers.candle-cash.send');
        Route::get('/customers/merge/candidates', [ShopifyEmbeddedCustomerMergeController::class, 'candidates'])
            ->name('customers.merge.candidates');
        Route::post('/customers/merge/preview', [ShopifyEmbeddedCustomerMergeController::class, 'preview'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('customers.merge.preview');
        Route::post('/customers/merge/{operation}/approve', [ShopifyEmbeddedCustomerMergeController::class, 'approve'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('customers.merge.approve');
        Route::get('/customers/merge/{operation}/status', [ShopifyEmbeddedCustomerMergeController::class, 'status'])
            ->name('customers.merge.status');
        Route::get('/messaging/bootstrap', [ShopifyEmbeddedMessagingController::class, 'bootstrap'])
            ->name('messaging.bootstrap');
        Route::get('/messaging/audience-summary', [ShopifyEmbeddedMessagingController::class, 'audienceSummary'])
            ->name('messaging.audience.summary');
        Route::get('/messaging/customers/search', [ShopifyEmbeddedMessagingController::class, 'searchCustomers'])
            ->name('messaging.customers.search');
        Route::get('/messaging/products/search', [ShopifyEmbeddedMessagingController::class, 'searchProducts'])
            ->name('messaging.products.search');
        Route::get('/messaging/media', [ShopifyEmbeddedMessagingController::class, 'mediaIndex'])
            ->name('messaging.media.index');
        Route::post('/messaging/media', [ShopifyEmbeddedMessagingController::class, 'mediaStore'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.media.store');
        Route::get('/messaging/groups', [ShopifyEmbeddedMessagingController::class, 'groups'])
            ->name('messaging.groups');
        Route::get('/messaging/groups/{group}', [ShopifyEmbeddedMessagingController::class, 'groupDetail'])
            ->name('messaging.groups.detail');
        Route::post('/messaging/groups', [ShopifyEmbeddedMessagingController::class, 'createGroup'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.groups.create');
        Route::patch('/messaging/groups/{group}', [ShopifyEmbeddedMessagingController::class, 'updateGroup'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.groups.update');
        Route::post('/messaging/send/individual', [ShopifyEmbeddedMessagingController::class, 'sendIndividual'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.send.individual');
        Route::post('/messaging/preview/group', [ShopifyEmbeddedMessagingController::class, 'previewGroup'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.preview.group');
        Route::post('/messaging/send/group', [ShopifyEmbeddedMessagingController::class, 'sendGroup'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.send.group');
        Route::get('/messaging/responses', [ShopifyEmbeddedMessagingController::class, 'responsesIndex'])
            ->name('messaging.responses.index');
        Route::get('/messaging/responses/{conversation}', [ShopifyEmbeddedMessagingController::class, 'responsesShow'])
            ->name('messaging.responses.show');
        Route::post('/wholesale/messaging/draft', [WholesaleEmailMessengerController::class, 'save'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wholesale.messaging.save');
        Route::post('/wholesale/messaging/photo', [WholesaleEmailMessengerController::class, 'resolvePhoto'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wholesale.messaging.photo');
        Route::post('/wholesale/messaging/test-send', [WholesaleEmailMessengerController::class, 'testSend'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('wholesale.messaging.test-send');
        Route::post('/rewards/birthdays/email/draft', [BirthdayEmailComposerController::class, 'save'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.birthdays.email.save');
        Route::post('/rewards/birthdays/email/photo', [BirthdayEmailComposerController::class, 'resolvePhoto'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.birthdays.email.photo');
        Route::post('/rewards/birthdays/email/test-send', [BirthdayEmailComposerController::class, 'testSend'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('rewards.birthdays.email.test-send');
        Route::post('/messaging/responses/{conversation}/actions', [ShopifyEmbeddedMessagingController::class, 'responsesUpdate'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.responses.update');
        Route::post('/messaging/responses/{conversation}/reply', [ShopifyEmbeddedMessagingController::class, 'responsesReply'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.responses.reply');
        Route::post('/messaging/campaigns/{campaign}/cancel', [ShopifyEmbeddedMessagingController::class, 'cancelCampaign'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.campaigns.cancel');
        Route::post('/messaging/smoke/sms', [ShopifyEmbeddedMessagingController::class, 'smokeSms'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.smoke.sms');
        Route::post('/messaging/smoke/email', [ShopifyEmbeddedMessagingController::class, 'smokeEmail'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.smoke.email');
        Route::post('/messaging/setup/complete', [ShopifyEmbeddedMessagingController::class, 'completeSetup'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.setup.complete');
        Route::post('/messaging/setup/support-alert', [ShopifyEmbeddedMessagingController::class, 'updateSupportAlertPhone'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.setup.support-alert.update');
        Route::post('/messaging/setup/sender-profile', [ShopifyEmbeddedMessagingController::class, 'saveSenderProfile'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.setup.sender-profile');
        Route::post('/messaging/setup/sender-test', [ShopifyEmbeddedMessagingController::class, 'testSenderProfile'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.setup.sender-test');
        Route::post('/messaging/setup/verification-refresh', [ShopifyEmbeddedMessagingController::class, 'refreshMessagingVerification'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.setup.verification-refresh');
        Route::get('/messaging/storefront-tracking/status', [ShopifyEmbeddedMessagingController::class, 'storefrontTrackingStatus'])
            ->name('messaging.storefront-tracking.status');
        Route::post('/messaging/storefront-tracking/connect-pixel', [ShopifyEmbeddedMessagingController::class, 'connectStorefrontPixel'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('messaging.storefront-tracking.connect-pixel');
        Route::get('/messaging/history', [ShopifyEmbeddedMessagingController::class, 'history'])
            ->name('messaging.history');
        Route::get('/settings/widgets', [ShopifyEmbeddedSettingsController::class, 'widgetSettings'])
            ->name('settings.widgets');
        Route::post('/settings/widgets', [ShopifyEmbeddedSettingsController::class, 'saveWidgetSettings'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.widgets.save');
        Route::get('/settings/fundraiser-invoicing', [ShopifyEmbeddedSettingsController::class, 'fundraiserInvoiceSettings'])
            ->name('settings.fundraiser-invoicing');
        Route::post('/settings/fundraiser-invoicing', [ShopifyEmbeddedSettingsController::class, 'saveFundraiserInvoiceSettings'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.fundraiser-invoicing.save');
        Route::get('/settings/fundraiser-invoicing/desk', [ShopifyEmbeddedSettingsController::class, 'fundraiserInvoiceDesk'])
            ->name('settings.fundraiser-invoicing.desk');
        Route::post('/fundraising/detect', [ShopifyEmbeddedSettingsController::class, 'detectFundraiserShopifyOrders'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('fundraising.detect');
        Route::post('/fundraising/orders/{order}/shipping', [ShopifyEmbeddedSettingsController::class, 'verifyFundraiserShipping'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('fundraising.orders.shipping');
        Route::post('/fundraising/invoices/{package}/create', [ShopifyEmbeddedSettingsController::class, 'createFundraiserQuickBooksInvoice'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('fundraising.invoices.create');
        Route::post('/fundraising/invoices/{package}/send', [ShopifyEmbeddedSettingsController::class, 'sendFundraiserQuickBooksInvoice'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('fundraising.invoices.send');
        Route::get('/fundraising/invoices/{package}/payment-link', [ShopifyEmbeddedSettingsController::class, 'fundraiserPaymentLink'])
            ->name('fundraising.invoices.payment-link');
        Route::get('/fundraising/invoices/existing-august', [ShopifyEmbeddedSettingsController::class, 'existingAugustFundraiserInvoice'])
            ->name('fundraising.invoices.existing-august');
        Route::post('/settings/fundraiser-invoicing/zapier-secret', [ShopifyEmbeddedSettingsController::class, 'rotateFundraiserZapierSecret'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.fundraiser-invoicing.zapier-secret');
        Route::post('/settings/fundraiser-invoicing/orders/{order}/approve', [ShopifyEmbeddedSettingsController::class, 'approveFundraiserOrder'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.fundraiser-invoicing.orders.approve');
        Route::post('/settings/fundraiser-invoicing/invoice-packages', [ShopifyEmbeddedSettingsController::class, 'prepareFundraiserInvoicePackage'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.fundraiser-invoicing.packages.prepare');
        Route::get('/settings/fundraiser-invoicing/invoice-packages/{package}/export', [ShopifyEmbeddedSettingsController::class, 'exportFundraiserInvoicePackage'])
            ->name('settings.fundraiser-invoicing.packages.export');
        Route::get('/development-notes/access', [ShopifyEmbeddedDevelopmentNotesController::class, 'access'])
            ->name('development-notes.access');
        Route::get('/development-notes/bootstrap', [ShopifyEmbeddedDevelopmentNotesController::class, 'bootstrap'])
            ->name('development-notes.bootstrap');
        Route::post('/development-notes/notes', [ShopifyEmbeddedDevelopmentNotesController::class, 'storeNote'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('development-notes.notes.store');
        Route::patch('/development-notes/notes/{note}', [ShopifyEmbeddedDevelopmentNotesController::class, 'updateNote'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('development-notes.notes.update');
        Route::delete('/development-notes/notes/{note}', [ShopifyEmbeddedDevelopmentNotesController::class, 'destroyNote'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('development-notes.notes.destroy');
        Route::post('/development-notes/change-logs', [ShopifyEmbeddedDevelopmentNotesController::class, 'storeChangeLog'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('development-notes.change-logs.store');
        Route::get('/settings/email', [ShopifyEmbeddedSettingsController::class, 'emailSettings'])
            ->name('settings.email');
        Route::post('/settings/email', [ShopifyEmbeddedSettingsController::class, 'saveEmailSettings'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.email.save');
        Route::post('/settings/email/validate', [ShopifyEmbeddedSettingsController::class, 'validateEmailSettings'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.email.validate');
        Route::post('/settings/email/test', [ShopifyEmbeddedSettingsController::class, 'sendTestEmail'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.email.test');
        Route::post('/settings/email/health', [ShopifyEmbeddedSettingsController::class, 'emailProviderHealth'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.email.health');
        Route::get('/settings/content', [ShopifyEmbeddedSettingsController::class, 'appContent'])
            ->name('settings.content');
        Route::post('/settings/content', [ShopifyEmbeddedSettingsController::class, 'saveAppContent'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.content.save');
        Route::post('/settings/content/publish', [ShopifyEmbeddedSettingsController::class, 'publishAppContent'])
            ->withoutMiddleware([VerifyCsrfToken::class])
            ->name('settings.content.publish');
    });
    Route::get('/auth/{store}', [ShopifyAuthController::class, 'auth'])->name('shopify.auth');
    Route::get('/reinstall/{store}', [ShopifyAuthController::class, 'reinstall'])->name('shopify.reinstall');
    Route::get('/callback/{store}', [ShopifyAuthController::class, 'callback'])->name('shopify.callback');
});

Route::prefix('auth/google')->name('auth.google.')->group(function () {
    Route::get('/redirect', [GoogleAuthController::class, 'redirect'])->middleware(['guest', 'auth.tenant.context'])->name('redirect');
    Route::get('/callback', [GoogleAuthController::class, 'callback'])
        ->middleware([\App\Http\Middleware\GoogleCallbackGuest::class, 'auth.tenant.context'])->name('callback');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/ui/workspace-search', \App\Http\Controllers\WorkspaceSearchController::class)->name('ui.workspace-search');
    Route::post('/ui/preferences', [UiPreferencesController::class, 'update'])->name('ui.preferences.update');
    Route::post('/ui/preferences/sidebar-order', [UiPreferencesController::class, 'updateSidebarOrder'])->name('ui.preferences.sidebar-order');
    Route::post('/ui/preferences/theme', [UiPreferencesController::class, 'updateTheme'])->name('ui.preferences.theme');
});

Route::middleware('signed')
    ->get('/rewards/policy/exports/signed/{tenant}/{type}', [ShopifyEmbeddedRewardsController::class, 'downloadSignedRewardsExport'])
    ->name('rewards.policy.exports.signed');

require __DIR__.'/settings.php';
require __DIR__.'/team.php';

// Published customer pages are resolved only after every explicit platform,
// Shopify, checkout, webhook, and workspace route has had precedence. A
// Laravel fallback avoids turning unrelated unknown methods into a 405 while
// keeping included-address and custom-domain rendering strictly host-scoped.
// Laravel's Route::fallback helper is GET-only. Marking this all-method route
// as a fallback preserves final-route precedence while allowing non-GET/HEAD
// misses to return the required 404 instead of a framework 405.
Route::any('/{managedWebsiteFallbackPath}', function (Request $request, ManagedWebsiteService $managedWebsites) {
    if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
        // Preserve a real route's normal 405 contract. Unknown paths match
        // only this final fallback and deliberately become a normal 404.
        $getProbe = $request->duplicate();
        $getProbe->setMethod('GET');
        $getRoute = app('router')->getRoutes()->match($getProbe);

        if (! $getRoute->isFallback) {
            throw new MethodNotAllowedHttpException($getRoute->methods());
        }

        abort(404);
    }

    if ($request->expectsJson()) {
        abort(404);
    }

    $context = $request->attributes->get('host_tenant_context');
    abort_unless(
        $context instanceof HostTenantContext
        && in_array($context->strategy, ['subdomain_slug', 'managed_website_custom_domain'], true)
        && $context->tenant instanceof \App\Models\Tenant,
        404,
    );

    $payload = $managedWebsites->publicPage($context->tenant, $request->path());
    abort_unless($payload !== null && $managedWebsites->publicHostAllowed($payload['site'], $request->getHost()), 404);

    if (isset($payload['redirect'])) {
        return redirect()->to(\App\Services\ManagedWebsite\WebsiteRedirects::url($request, $payload['redirect'], $payload['site']), 301);
    }

    return view('managed-website.public', $payload + ['tenant' => $context->tenant]);
})->where('managedWebsiteFallbackPath', '.*')
    ->fallback()
    ->name('managed-website.public.fallback');

// Opaque recipient tokens authorize only marketing opt-out; no session or login required.
Route::get('/email/unsubscribe', [\App\Http\Controllers\Marketing\MarketingEmailUnsubscribeController::class, 'show'])->name('marketing.email.unsubscribe');
Route::post('/email/unsubscribe', [\App\Http\Controllers\Marketing\MarketingEmailUnsubscribeController::class, 'store'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class])
    ->name('marketing.email.unsubscribe.store');

require __DIR__.'/soccer.php';

require __DIR__.'/ai-branch.php';

require __DIR__.'/website-invoices.php';

require __DIR__.'/pos.php';

require __DIR__.'/campus-demo.php';

Route::get('/stockists/preview/{store}', [\App\Http\Controllers\StockistLocatorController::class, 'preview'])->whereNumber('store')->middleware('throttle:60,1')->name('stockists.preview');

Route::get('/stockists', [\App\Http\Controllers\StockistLocatorController::class, 'index'])->name('shopify.embedded.stockists');

Route::get('/stockists/assets/{file}', [\App\Http\Controllers\StockistLocatorController::class, 'asset'])->where('file', '[A-Za-z0-9_.-]+')->name('stockists.assets');

require __DIR__.'/square-customer.php';

require __DIR__.'/watershed.php';
require __DIR__.'/community.php';
