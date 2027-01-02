<?php

use App\Http\Controllers\Marketplace\AccountController;
use App\Http\Controllers\Marketplace\CommunityLoginController;
use App\Http\Controllers\Marketplace\EvergroveChannelController;
use App\Http\Controllers\Marketplace\MakerController;
use App\Http\Controllers\Marketplace\MakerConversationController;
use App\Http\Controllers\Marketplace\MakerVideoController;
use App\Http\Controllers\Marketplace\MakerVideoUploadController;
use App\Http\Controllers\Marketplace\OpeningController;
use App\Http\Controllers\Marketplace\OperatorController;
use App\Http\Controllers\Marketplace\ProductReviewController;
use App\Http\Controllers\Marketplace\ShopifyWebhookController;
use App\Http\Controllers\Marketplace\SocialVideoImportController;
use App\Http\Controllers\Marketplace\StorefrontController;
use App\Http\Controllers\Marketplace\VideoReviewController;
use App\Http\Controllers\Marketplace\WatchController;
use App\Http\Controllers\Marketplace\WorkspaceController;
use App\Http\Middleware\MarketplaceAppHost;
use App\Http\Middleware\MarketplacePublicHost;
use Illuminate\Support\Facades\Route;

Route::get('/marketplace/preview', \App\Http\Controllers\Marketplace\AccountPreviewController::class)
    ->middleware('auth')->name('marketplace.preview');

require __DIR__.'/marketplace-banners.php';

if (config('marketplace.host')) {
    Route::domain(config('marketplace.host'))->middleware(MarketplacePublicHost::class)->name('marketplace.public.')->group(function (): void {
        Route::get('/', [StorefrontController::class, 'home'])->name('home');
        Route::get('/early-access', [OpeningController::class, 'show'])->name('opening');
        Route::post('/early-access', [OpeningController::class, 'signup'])->middleware('throttle:6,10,mm-opening')->name('opening.signup');
        Route::get('/stories', [StorefrontController::class, 'index'])->name('stories');
        Route::post('/stories/town', [\App\Http\Controllers\Marketplace\CustomerProfileController::class, 'saveTown'])
            ->middleware('throttle:12,1,mm-following-town')->name('stories.town');
        Route::get('/api/v1/browse', [\App\Http\Controllers\Marketplace\GuestBrowseController::class, '__invoke'])->middleware('throttle:90,1,mm-browse')->name('guest.browse');
        Route::get('/market-feed', [\App\Http\Controllers\Marketplace\MarketController::class, 'feed'])->name('market-feed');
        Route::get('/makers', [StorefrontController::class, 'makers'])->name('makers');
        Route::get('/help', [\App\Http\Controllers\Marketplace\HelpController::class, 'show'])->name('help');
        Route::post('/help', [\App\Http\Controllers\Marketplace\HelpController::class, 'store'])->middleware('throttle:4,10,mm-help')->name('help.send');
        Route::post('/shop/market', [StorefrontController::class, 'chooseMarket'])->middleware('throttle:30,1,mm-shop-market')->name('shop.market');
        Route::get('/shop', [StorefrontController::class, 'shop'])->name('shop');
        Route::get('/stave-and-rise', \App\Http\Controllers\Marketplace\StaveRiseShowroomController::class)->name('shop.stave-rise');
        Route::get('/shop/goods/{makerSlug}/{productSlug}', [StorefrontController::class, 'editorialProduct'])->name('shop.good');
        Route::get('/shop/store/{selection}', [\App\Http\Controllers\Marketplace\SelectedCatalogController::class, 'visit'])->whereNumber('selection')->middleware('throttle:40,1')->name('selected-catalog.visit');
        Route::prefix('/maker/{id}/store-catalog')->whereNumber('id')->controller(\App\Http\Controllers\Marketplace\SelectedCatalogController::class)->group(function (): void {
            Route::get('/', 'show')->middleware('throttle:30,1,mm-catalog-browse')->name('selected-catalog');
            Route::post('/shop-pay/{installation}', 'shopPay')->whereNumber('installation')->middleware('throttle:10,1')->name('selected-catalog.shop-pay');
            Route::post('/', 'select')->middleware('throttle:30,1,mm-catalog-select')->name('selected-catalog.select');
            Route::post('/updates', 'updates')->middleware('throttle:6,1,mm-catalog-updates')->name('selected-catalog.updates');
            Route::delete('/{selection}', 'remove')->whereNumber('selection')->name('selected-catalog.remove');
        });
        Route::get('/shop/category/{categorySlug}', [StorefrontController::class, 'shop'])->name('shop.category');
        Route::get('/maker/{id}/store-catalog/checkout/{installation}', \App\Http\Controllers\Marketplace\ShopifyCheckoutStatusController::class)
            ->whereNumber(['id', 'installation'])->name('selected-catalog.checkout');
        Route::post('/maker/{id}/store-catalog/checkout/{installation}', \App\Http\Controllers\Marketplace\ShopifyCheckoutStatusController::class)
            ->whereNumber(['id', 'installation'])->middleware('throttle:6,1,mm-shopify-billing')->name('selected-catalog.checkout.check');
        Route::prefix('/studio-auth/meta')->middleware('throttle:30,1,studio-meta')->group(function (): void {
            Route::get('/start', [\App\Http\Controllers\Marketplace\StudioMetaController::class, 'start'])->name('studio.meta.start');
            Route::get('/callback', [\App\Http\Controllers\Marketplace\StudioMetaController::class, 'callback'])->name('studio.meta.callback');
            Route::post('/redeem', [\App\Http\Controllers\Marketplace\StudioMetaController::class, 'redeem'])
                ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->name('studio.meta.redeem');
        });
        require __DIR__.'/marketplace-video-catalog.php';
        require __DIR__.'/marketplace-community.php';
        Route::prefix('phone')->name('phone.')->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->group(function (): void {
            Route::post('/event-alerts/{ref}', [\App\Http\Controllers\Marketplace\SupportPhoneController::class, 'alertStatus'])->whereUuid('ref')->name('alert-status');
            Route::post('/texts', [\App\Http\Controllers\Marketplace\SupportPhoneController::class, 'sms'])->name('texts');
            Route::post('/voicemail', [\App\Http\Controllers\Marketplace\SupportPhoneController::class, 'voice'])->name('voice');
            Route::post('/recording', [\App\Http\Controllers\Marketplace\SupportPhoneController::class, 'recording'])->name('recording');
            Route::post('/goodbye', [\App\Http\Controllers\Marketplace\SupportPhoneController::class, 'goodbye'])->name('goodbye');
        });
        require __DIR__.'/marketplace-alerts.php';
        require __DIR__.'/marketplace-assistant.php';
        require __DIR__.'/marketplace-customer-favorites.php';
        require __DIR__.'/marketplace-organizers.php';
        require __DIR__.'/marketplace-discussion.php';
        require __DIR__.'/marketplace-tr.php';
        require __DIR__.'/marketplace-organizer-chat.php';

        Route::controller(\App\Http\Controllers\Marketplace\TravelersRestController::class)->group(function (): void {
            Route::get('/Tr', 'index')->name('tr');
            Route::match(['get', 'post'], '/Tr/connect/{maker}', [\App\Http\Controllers\Marketplace\DirectoryConnectionController::class, '__invoke'])
                ->whereNumber('maker')->middleware('throttle:25,10,tr-connect')->name('tr.connect');
            Route::get('/tr', 'index')->name('tr.lower');
            Route::get('/Tr/admin', 'desk')->name('tr.admin');
            Route::get('/Tr/media', 'media')->name('tr.media');
            Route::match(['get', 'post'], '/Tr/claim/{maker}', 'claim')->whereNumber('maker')->middleware('throttle:mm-directory-claim')->name('tr.claim');
        });
        require __DIR__.'/marketplace-layout.php';
        Route::prefix('/organizer/markets/{marketId}/messages')->whereNumber('marketId')->controller(\App\Http\Controllers\Marketplace\MarketMessagesController::class)->group(function (): void {
            Route::get('/', 'index')->name('organizer.messages');
            Route::post('/', 'send')->middleware('throttle:30,1,mm-room')->name('organizer.messages.send');
            Route::get('/{entry}/file', 'file')->whereNumber('entry')->name('organizer.messages.file');
        });
        require __DIR__.'/marketplace-applications.php';
        require __DIR__.'/marketplace-bring.php';
        require __DIR__.'/marketplace-purchases.php';
        require __DIR__.'/marketplace-field.php';
        require __DIR__.'/marketplace-appearance-tools.php';
        require __DIR__.'/marketplace-demo.php';
        require __DIR__.'/marketplace-closeout.php';
        require __DIR__.'/marketplace-mondays.php';
        Route::get('/account/my-markets', [\App\Http\Controllers\Marketplace\MarketLifeController::class, 'index'])->name('market-life');
        require __DIR__.'/marketplace-life.php';
        Route::prefix('organizer/markets/{marketId}/payments')->whereNumber('marketId')->controller(\App\Http\Controllers\Marketplace\BoothPaymentController::class)->group(function () {
            Route::get('/', 'index')->name('organizer.payments');
            Route::post('/', 'update')->middleware('throttle:30,1,mm-booth-pay')->name('organizer.payments.update');
        });
        Route::post('/webhooks/booth-invoices', [\App\Http\Controllers\Marketplace\BoothPaymentController::class, 'webhook'])
            ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->name('organizer.invoice.webhook');
        require __DIR__.'/marketplace-event-pickup.php';
        Route::post('/account/orders/{orderId}/lines/{lineId}/returns', [\App\Http\Controllers\Marketplace\MakerReturnController::class, 'requestReturn'])->whereNumber(['orderId', 'lineId'])->middleware('throttle:12,1')->name('returns.request');
        Route::get('/maker/{makerId}/returns', [\App\Http\Controllers\Marketplace\MakerReturnController::class, 'maker'])->whereNumber('makerId')->name('returns.maker');
        Route::post('/maker/{makerId}/returns/{caseId}', [\App\Http\Controllers\Marketplace\MakerReturnController::class, 'review'])->whereNumber(['makerId', 'caseId'])->middleware('throttle:20,1')->name('returns.review');
        Route::get('/maker/{id}/stats', [\App\Http\Controllers\Marketplace\MakerStatsController::class, 'show'])->whereNumber('id')->name('maker.stats');
        Route::get('/maker/{id}/activity', [\App\Http\Controllers\Marketplace\MakerStatsController::class, 'dashboard'])->whereNumber('id')->middleware('throttle:60,1,mm-shop-activity')->name('maker.activity');
        Route::post('/local-ads/{campaign}/visit', [\App\Http\Controllers\Marketplace\LocalAdController::class, 'visit'])->whereNumber('campaign')->middleware('throttle:40,1,mm-local-ad-click')->name('advertising.visit');
        Route::post('/local-ads/{campaign}/measure', [\App\Http\Controllers\Marketplace\LocalAdController::class, 'measure'])->whereNumber('campaign')->middleware('throttle:40,1,mm-local-ad')->name('advertising.measure');
        Route::post('/maker/{id}/advertising/{campaign}/decision', [\App\Http\Controllers\Marketplace\LocalAdController::class, 'decide'])->whereNumber(['id', 'campaign'])->name('advertising.decide');
        Route::get('/advertising', [\App\Http\Controllers\Marketplace\AdvertisingController::class, 'index'])->name('advertising');
        Route::post('/maker/{id}/advertising', [\App\Http\Controllers\Marketplace\AdvertisingController::class, 'requestPlacement'])->whereNumber('id')->middleware('throttle:8,60,mm-ad-request')->name('maker.advertising');
        Route::view('/seller-fees', 'marketplace.seller-fees')->name('fees');
        Route::view('/our-story', 'marketplace.our-story')->name('our-story');
        Route::get('/markets', [\App\Http\Controllers\Marketplace\MarketController::class, 'index'])->name('markets');
        Route::get('/markets/past-makers', [\App\Http\Controllers\Marketplace\MarketController::class, 'pastMakers'])->name('markets.past-makers');
        Route::get('/markets/venues/{venue}', [\App\Http\Controllers\Marketplace\MarketController::class, 'venue'])
            ->where('venue', '[a-z0-9-]+')->name('markets.venue');
        Route::get('/markets/{slug}/shop', \App\Http\Controllers\Marketplace\MarketShopController::class)->name('markets.shop');
        Route::get('/markets/{slug}', [\App\Http\Controllers\Marketplace\MarketController::class, 'show'])->name('markets.show');
        Route::prefix('/maker/{id}/studio/social')->whereNumber('id')->middleware('throttle:20,1')->group(function () {
            Route::get('/accounts', [SocialVideoImportController::class, 'accounts'])->name('maker.social.accounts');
            Route::get('/{platform}/{account}', [SocialVideoImportController::class, 'clips'])->whereIn('platform', ['instagram', 'facebook'])->whereNumber('account');
            Route::post('/{platform}/{account}/{clip}', [SocialVideoImportController::class, 'file'])->whereIn('platform', ['instagram', 'facebook'])->whereNumber(['account', 'clip']);
        });
        Route::post('/maker/{id}/studio/request-access', [MakerVideoController::class, 'requestAccess'])
            ->whereNumber('id')->middleware('throttle:8,60,mm-request-video')->name('maker.videos.request-access');
        Route::post('/maker/{id}/studio/connection', [\App\Http\Controllers\Marketplace\StudioConnectionController::class, 'grant'])
            ->whereNumber('id')->middleware('throttle:10,60,mm-maker-studio-grant')->name('maker.studio.grant');
        Route::prefix('/studio-api/makers/{id}')->whereNumber('id')
            ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
            ->middleware(\App\Http\Middleware\MakerStudioToken::class)->group(function (): void {
                Route::prefix('/live/{session}')->whereUuid('session')->group(function (): void {
                    Route::post('/youtube', [\App\Http\Controllers\Marketplace\MakerLiveController::class, 'youtube'])->middleware('throttle:30,1,mm-live-youtube')->name('studio.live.youtube');
                    Route::post('/', [\App\Http\Controllers\Marketplace\MakerLiveController::class, 'start'])->middleware('throttle:12,60,mm-live-start')->name('studio.live.start');
                    Route::post('/pulse', [\App\Http\Controllers\Marketplace\MakerLiveController::class, 'pulse'])->middleware('throttle:60,1,mm-live-pulse')->name('studio.live.pulse');
                    Route::post('/end', [\App\Http\Controllers\Marketplace\MakerLiveController::class, 'stop'])->middleware('throttle:30,1,mm-live-end')->name('studio.live.end');
                });
                Route::get('/account', [\App\Http\Controllers\Marketplace\StudioConnectionController::class, 'account'])->middleware('throttle:60,1,mm-studio-account')->name('studio.account');
                Route::post('/drafts', [\App\Http\Controllers\Marketplace\StudioConnectionController::class, 'draft'])->middleware('throttle:30,60,mm-studio-draft')->name('studio.draft');
                Route::prefix('/uploads/{token}')->whereUuid('token')->group(function (): void {
                    Route::post('/', [MakerVideoUploadController::class, 'start'])->middleware('throttle:30,1,mm-studio-start')->name('studio.start');
                    Route::post('/parts/{index}', [MakerVideoUploadController::class, 'chunk'])->whereNumber('index')->middleware('throttle:600,1,mm-studio-chunk')->name('studio.chunk');
                    Route::post('/finish', [MakerVideoUploadController::class, 'finish'])->middleware('throttle:30,1,mm-studio-finish')->name('studio.finish');
                });
            });
        Route::get('/watch/live/{session}/player', [\App\Http\Controllers\Marketplace\MakerLiveController::class, 'player'])->whereUuid('session')->middleware('throttle:90,1,mm-live-player')->name('live.player');
        Route::get('/watch', [WatchController::class, 'index'])->name('watch');
        Route::get('/watch/clips', [WatchController::class, 'index'])->name('watch.clips');
        Route::get('/watch/{videoId}/shop', \App\Http\Controllers\Marketplace\ClipShopController::class)->whereNumber('videoId')->middleware('throttle:30,1,mm-clip-shop')->name('watch.clip-shop');
        Route::get('/watch/live', [WatchController::class, 'live'])->name('watch.live');
        Route::get('/watch/{videoId}', [WatchController::class, 'show'])->whereNumber('videoId')->name('watch.show');
        Route::get('/watch/discussion/{entry}', [\App\Http\Controllers\Marketplace\VideoCommentController::class, 'show'])->whereNumber('entry')->name('watch.discussion');
        Route::post('/watch/{videoId}/comments', [\App\Http\Controllers\Marketplace\VideoCommentController::class, 'store'])->whereNumber('videoId')->middleware('throttle:mm-community-entry')->name('watch.comments');
        Route::post('/watch/{videoId}/comments/{entry}/like', [\App\Http\Controllers\Marketplace\VideoCommentController::class, 'like'])->whereNumber(['videoId', 'entry'])->middleware('throttle:60,1,mm-video-likes')->name('watch.comments.like');
        Route::post('/watch/{videoId}/comments/{entry}/report', [\App\Http\Controllers\Marketplace\VideoCommentController::class, 'report'])->whereNumber(['videoId', 'entry'])->middleware('throttle:12,60,mm-video-reports')->name('watch.comments.report');
        Route::post('/watch/{videoId}/comments/{entry}/withdraw', [\App\Http\Controllers\Marketplace\VideoCommentController::class, 'withdraw'])->whereNumber(['videoId', 'entry'])->middleware('throttle:30,1,mm-video-withdraw')->name('watch.comments.withdraw');
        Route::get('/watch/{videoId}/film', [WatchController::class, 'file'])->whereNumber('videoId')->name('watch.file');
        Route::get('/watch/{videoId}/poster.jpg', [WatchController::class, 'poster'])->whereNumber('videoId')->name('watch.poster');
        Route::get('/watch/{videoId}/captions.vtt', [WatchController::class, 'captions'])->whereNumber('videoId')->name('watch.captions');
        Route::post('/watch/{videoId}/like', [WatchController::class, 'like'])->whereNumber('videoId')->middleware('throttle:60,1,mm-video-like')->name('watch.like');
        Route::post('/watch/{videoId}/play', [WatchController::class, 'viewed'])->whereNumber('videoId')->middleware('throttle:60,1')->name('watch.play');
        Route::post('/watch/{videoId}/products/{tagId}', [WatchController::class, 'shop'])->whereNumber(['videoId', 'tagId'])->middleware('throttle:60,1')->name('watch.shop');
        Route::get('/maker/{id}/studio', [MakerVideoController::class, 'index'])->whereNumber('id')->name('maker.videos');
        Route::post('/maker/{id}/studio/features/{clip}', [\App\Http\Controllers\Marketplace\MakerFeatureController::class, 'visibility'])
            ->whereNumber('id')->where('clip', '[a-z0-9-]+')->middleware('throttle:30,1,mm-shop-features')->name('maker.videos.visibility');
        Route::get('/maker/{id}/studio/open/{target}', [MakerVideoController::class, 'openKit'])->whereNumber('id')
            ->whereIn('target', ['clip-1', 'clip-2', 'clip-3', 'shop-images', 'features', 'products', 'import', 'dates', 'intro'])->name('maker.videos.open-kit');
        Route::get('/maker/{id}/studio/files/{name}', [MakerVideoController::class, 'kitFile'])->whereNumber('id')
            ->where('name', '[a-z0-9-]+\.(jpg|png|mp4|vtt)')->name('maker.videos.file');
        Route::post('/maker/{id}/studio/keep/{slot}', [MakerVideoController::class, 'keepClip'])->whereNumber('id')
            ->whereIn('slot', ['1', '2', '3'])->middleware('throttle:20,60')->name('maker.videos.keep');
        Route::match(['get', 'post'], '/maker/{id}/studio/youtube', [MakerVideoController::class, 'youtube'])->whereNumber('id')->middleware('throttle:15,1,mm-youtube')->name('maker.videos.youtube');
        Route::get('/maker/{id}/studio/{videoId}/cover', [MakerVideoController::class, 'cover'])->whereNumber(['id', 'videoId'])->name('maker.videos.cover');
        Route::get('/watch/shared/{videoId}/{key}/{asset?}', \App\Http\Controllers\Marketplace\SharedVideoController::class)->whereNumber('videoId')->where('key', '[a-f0-9]{64}')->whereIn('asset', ['film', 'poster', 'captions'])->name('watch.shared');
        Route::prefix('/maker/{id}/studio/uploads/{token}')->where(['id' => '[0-9]+', 'token' => '[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}'])->group(function () {
            Route::post('/', [MakerVideoUploadController::class, 'start'])->middleware('throttle:30,1')->name('maker.videos.upload.start');
            Route::post('/parts/{index}', [MakerVideoUploadController::class, 'chunk'])->where('index', '[0-9]{1,4}')->middleware('throttle:600,1')->name('maker.videos.upload.chunk');
            Route::post('/finish', [MakerVideoUploadController::class, 'finish'])->middleware('throttle:30,1')->name('maker.videos.upload.finish');
            Route::delete('/', [MakerVideoUploadController::class, 'cancel'])->middleware('throttle:30,1')->name('maker.videos.upload.cancel');
        });
        Route::get('/maker/{id}/studio/new', [MakerVideoController::class, 'edit'])->whereNumber('id')->name('maker.videos.new');
        Route::post('/maker/{id}/studio', [MakerVideoController::class, 'save'])->whereNumber('id')->middleware('throttle:20,60')->name('maker.videos.create');
        Route::get('/maker/{id}/studio/{videoId}', [MakerVideoController::class, 'edit'])->whereNumber(['id', 'videoId'])->name('maker.videos.edit');
        Route::post('/maker/{id}/studio/{videoId}', [MakerVideoController::class, 'save'])->whereNumber(['id', 'videoId'])->middleware('throttle:30,60')->name('maker.videos.save');
        Route::get('/maker/{id}/studio/{videoId}/source', [MakerVideoController::class, 'source'])->whereNumber(['id', 'videoId'])->name('maker.videos.source');
        Route::get('/products/{slug}', [StorefrontController::class, 'product'])->name('product');
        Route::post('/makers/{slug}/follow', [StorefrontController::class, 'follow'])->middleware('throttle:60,1')->name('maker.follow');
        Route::get('/makers/{slug}', [StorefrontController::class, 'maker'])->name('maker');
        Route::get('/makers/{slug}/clips/{clip}', [\App\Http\Controllers\Marketplace\MakerFeatureController::class, 'show'])
            ->where('clip', '[a-z0-9-]+')->name('maker.feature');
        Route::get('/makers/{slug}/preview/{clip}', [\App\Http\Controllers\Marketplace\MakerFeatureController::class, 'preview'])
            ->where('clip', '[a-z0-9-]+')->name('maker.feature.preview');
        Route::get('/makers/{slug}/features/{name}', [\App\Http\Controllers\Marketplace\MakerFeatureController::class, 'asset'])
            ->where('name', '[a-z0-9-]+\.(mp4|jpg|vtt|webp)')->name('maker.feature.asset');
        Route::controller(MakerConversationController::class)->group(function (): void {
            Route::get('/account/messages', 'inbox')->name('account.messages');
            Route::get('/account/makers/{id}/messages', 'shopperThread')->whereNumber('id')->name('account.maker-messages');
            Route::post('/account/makers/{id}/messages', 'shopperAction')->whereNumber('id')->middleware('throttle:24,1,mm-shopper-chat')->name('account.maker-messages.send');
            Route::get('/maker/{id}/audience', 'audience')->whereNumber('id')->name('maker.audience');
            Route::get('/maker/{id}/messages/{threadId}', 'makerThread')->whereNumber(['id', 'threadId'])->name('maker.conversation');
            Route::post('/maker/{id}/messages/{threadId}', 'makerAction')->whereNumber(['id', 'threadId'])->middleware('throttle:24,1,mm-maker-chat')->name('maker.conversation.send');
        });
        Route::get('/makers/{slug}/photos/{photo}', [\App\Http\Controllers\Marketplace\MakerPhotoController::class, 'show'])->whereUuid('photo')->name('maker.photo');
        Route::get('/policies/merchant-data', [EvergroveChannelController::class, 'agreement'])->name('channel.agreement');
        Route::post('/maker/{id}/store-catalog/agreements/{installation}', [EvergroveChannelController::class, 'renew'])->whereNumber(['id', 'installation'])->middleware('throttle:10,1')->name('channel.renew');
        Route::get('/maker/{id}/store-catalog/agreements/{reference}', [EvergroveChannelController::class, 'receipt'])->whereNumber('id')->whereUuid('reference')->name('channel.agreement-receipt');
        Route::get('/policies/{type}', [StorefrontController::class, 'policy'])->name('policy');
        Route::post('/policies/privacy/shopify-video', [StorefrontController::class, 'shopifyVideoChoice'])->middleware('throttle:20,1,mm-shopify-video')->name('policy.shopify-video');
        require __DIR__.'/marketplace-labels.php';
        require __DIR__.'/marketplace-delivery.php';
        Route::post('/cart/delivery', [StorefrontController::class, 'delivery'])->middleware('throttle:30,1,mm-delivery')->name('cart.delivery');
        Route::post('/cart/shipping', [StorefrontController::class, 'shipping'])->middleware('throttle:6,1,mm-quote')->name('cart.shipping');
        Route::get('/maker/{id}/quality', [\App\Http\Controllers\Marketplace\MakerQualityController::class, 'show'])->whereNumber('id')->name('maker.quality');
        Route::get('/maker/{id}/quality/timing/{orderId?}', [\App\Http\Controllers\Marketplace\MakerQualityController::class, 'timing'])
            ->whereNumber(['id', 'orderId'])->name('maker.quality.timing');
        Route::post('/maker/{id}/quality', [\App\Http\Controllers\Marketplace\MakerQualityController::class, 'appeal'])->whereNumber('id')->middleware('throttle:6,1,mm-quality')->name('maker.quality.appeal');
        Route::get('/maker/{id}/launch', [\App\Http\Controllers\Marketplace\SellerLaunchController::class, 'show'])->whereNumber('id')->name('maker.setup');
        Route::post('/maker/{id}/launch', [\App\Http\Controllers\Marketplace\SellerLaunchController::class, 'update'])->whereNumber('id')->middleware('throttle:12,1,mm-launch')->name('maker.setup.save');
        Route::get('/cart', [StorefrontController::class, 'cart'])->name('cart');
        Route::post('/cart/add', [StorefrontController::class, 'add'])->middleware('throttle:60,1,mm-cart-add')->name('cart.add');
        Route::post('/cart/quantity', [StorefrontController::class, 'quantity'])->middleware('throttle:60,1,mm-quantity')->name('cart.quantity');
        Route::post('/cart/remove', [StorefrontController::class, 'remove'])->name('cart.remove');
        Route::post('/checkout', [StorefrontController::class, 'checkout'])->middleware('throttle:10,1,mm-checkout-start')->name('checkout');
        Route::post('/checkout/{uuid}/close', [StorefrontController::class, 'closeCheckout'])->whereUuid('uuid')->middleware('throttle:10,1,mm-checkout-close')->name('checkout.close');
        Route::post('/checkout/{uuid}/cancel', [\App\Http\Controllers\Marketplace\CardWindowController::class, 'cancel'])->whereUuid('uuid')->middleware('throttle:20,1,mm-checkout-cancel')->name('checkout.cancel');
        Route::post('/checkout/{uuid}/refresh', [\App\Http\Controllers\Marketplace\CardWindowController::class, 'refresh'])->whereUuid('uuid')->middleware('throttle:30,1,mm-checkout-refresh')->name('checkout.refresh');
        Route::post('/checkout/{uuid}/check-access', [\App\Http\Controllers\Marketplace\CardWindowController::class, 'checkAccess'])->whereUuid('uuid')->middleware('throttle:20,1,mm-checkout-access')->name('checkout.check-access');
        Route::get('/checkout/{uuid}/paypal', [\App\Http\Controllers\Marketplace\PayPalController::class, 'show'])->name('paypal');
        Route::post('/checkout/{uuid}/paypal', [\App\Http\Controllers\Marketplace\PayPalController::class, 'act'])->middleware('throttle:15,1')->name('paypal.act');
        Route::get('/checkout/{uuid}/shop-pay', [\App\Http\Controllers\Marketplace\WalletController::class, 'show'])->name('wallet');
        Route::post('/checkout/{uuid}/shop-pay', [\App\Http\Controllers\Marketplace\WalletController::class, 'event'])->middleware('throttle:60,1')->name('wallet.event');
        Route::post('/checkout/{uuid}/shop-pay/cancel', [\App\Http\Controllers\Marketplace\WalletController::class, 'cancel'])->name('wallet.cancel');
        Route::get('/checkout/{uuid}', [StorefrontController::class, 'progress'])->name('checkout.status');
        Route::controller(EvergroveChannelController::class)->middleware('throttle:30,1,mm-direct-link')->group(function (): void {
            Route::post('/account/shopify', 'beginSignIn')->name('channel.sign-in');
            Route::post('/shopify/connect/{handle}/login', 'finishSignIn')->where('handle', '[A-Za-z0-9]{56}')
                ->middleware('throttle:marketplace-sign-in-links')->name('channel.login');
            Route::post('/sell/shopify', 'signup')->name('channel.signup');
            Route::match(['get', 'post'], '/maker/{id}/shopify/setup', 'setup')->whereNumber('id')->name('channel.setup');
            Route::get('/shopify/connect/{handle}', 'link')->where('handle', '[A-Za-z0-9]{56}')->name('channel.link');
            Route::post('/shopify/connect/{handle}', 'authorizeLink')->where('handle', '[A-Za-z0-9]{56}')->name('channel.authorize');
            Route::get('/shopify/disconnect/{handle}', 'confirmDisconnect')->where('handle', '[A-Za-z0-9]{56}')->name('channel.disconnect');
            Route::post('/shopify/disconnect/{handle}', 'disconnect')->where('handle', '[A-Za-z0-9]{56}')->name('channel.disconnect.submit');
        });
        Route::get('/join', [AccountController::class, 'index'])->name('join');
        Route::get('/join/{path}', [AccountController::class, 'index'])->whereIn('path', array_keys(AccountController::PATHS))->name('join.path');
        Route::post('/join/{path}', [AccountController::class, 'sendForPath'])->whereIn('path', array_keys(AccountController::PATHS))->middleware('throttle:marketplace-sign-in-links')->name('join.submit');
        Route::post('/join/{path}/auth/{provider}', [CommunityLoginController::class, 'signup'])
            ->whereIn('path', array_keys(AccountController::PATHS))->whereIn('provider', ['facebook', 'google'])
            ->middleware('throttle:12,10,mm-social-start')->name('join.oauth');
        Route::post('/account/profile', [\App\Http\Controllers\Marketplace\CustomerProfileController::class, 'save'])->middleware('throttle:30,1')->name('account.profile');
        Route::post('/account/profile/town', [\App\Http\Controllers\Marketplace\CustomerProfileController::class, 'saveTown'])->middleware('throttle:30,1')->name('account.profile.town');
        Route::get('/account/photo', [\App\Http\Controllers\Marketplace\CustomerProfileController::class, 'photo'])->name('account.photo');
        Route::get('/account', [AccountController::class, 'index'])->name('account');
        Route::match(['get', 'post'], '/account/auth/{provider}', [CommunityLoginController::class, 'start'])->whereIn('provider', ['google', 'facebook'])->middleware('throttle:12,10,mm-social-start')->name('oauth.start');
        Route::post('/account/password', [\App\Http\Controllers\Marketplace\MemberPasswordController::class, 'login'])->middleware('throttle:marketplace-password')->name('password.login');
        Route::get('/account/set-password', [\App\Http\Controllers\Marketplace\MemberPasswordController::class, 'setup'])->name('password.setup');
        Route::post('/account/set-password', [\App\Http\Controllers\Marketplace\MemberPasswordController::class, 'save'])->middleware('throttle:mm-set-password')->name('password.save');
        Route::get('/account/facebook/email', [CommunityLoginController::class, 'facebookEmail'])->name('facebook.email');
        Route::post('/account/facebook/email', [CommunityLoginController::class, 'facebookEmail'])->middleware('throttle:marketplace-sign-in-links')->name('facebook.email.send');
        Route::get('/account/auth/{provider}/callback', [CommunityLoginController::class, 'callback'])->whereIn('provider', ['google', 'facebook'])->middleware('throttle:10,10,mm-social-return')->name('oauth.callback');
        require __DIR__.'/marketplace-authenticator.php';
        Route::post('/account/link', [AccountController::class, 'send'])->middleware('throttle:marketplace-sign-in-links')->name('account.link');
        Route::post('/account/signup-source', [AccountController::class, 'signupSource'])->middleware('throttle:16,1,mm-signup-source')->name('signup-source');
        Route::get('/account/verify/{token}', [AccountController::class, 'verify'])->name('account.verify');
        Route::post('/account/verify/{token}', [AccountController::class, 'consume'])->middleware('throttle:mm-confirm-link')->name('account.consume');
        Route::post('/account/logout', [AccountController::class, 'logout'])->name('account.logout');
        Route::get('/account/pickup-chat/{entry}', [\App\Http\Controllers\Marketplace\OrderCorrespondenceController::class, 'pickup'])
            ->whereNumber('entry')->name('account.pickup-chat');
        Route::post('/account/pickup-chat/{entry}', [\App\Http\Controllers\Marketplace\OrderCorrespondenceController::class, 'pickup'])
            ->whereNumber('entry')->middleware('throttle:20,1,mm-pickup-contact')->name('account.pickup-chat.save');
        foreach (['account', 'maker'] as $role) {
            Route::get('/'.$role.'/orders/{orderId}/shops/{makerId}/contact', \App\Http\Controllers\Marketplace\OrderCorrespondenceController::class)
                ->whereNumber(['orderId', 'makerId'])->name($role.'.order-contact');
            Route::post('/'.$role.'/orders/{orderId}/shops/{makerId}/contact', \App\Http\Controllers\Marketplace\OrderCorrespondenceController::class)
                ->whereNumber(['orderId', 'makerId'])->middleware('throttle:20,1,mm-order-contact')->name($role.'.order-contact.save');
        }
        Route::get('/account/orders', [AccountController::class, 'orders'])->name('account.orders');
        Route::get('/account/orders/{id}', [AccountController::class, 'order'])->whereNumber('id')->name('account.order');
        Route::match(['get', 'post'], '/account/orders/{id}/shop-again', \App\Http\Controllers\Marketplace\ShopAgainController::class)
            ->whereNumber('id')->middleware('throttle:30,1,mm-shop-again')->name('account.shop-again');
        Route::prefix('/account/orders/{orderId}/lines/{lineId}/review')->whereNumber(['orderId', 'lineId'])->group(function () {
            Route::get('/', [ProductReviewController::class, 'show'])->name('reviews.show');
            Route::post('/draft', [ProductReviewController::class, 'saveDraft'])->middleware('throttle:20,1,mm-review-draft')->name('reviews.draft');
            Route::post('/', [ProductReviewController::class, 'store'])->middleware('throttle:12,1,mm-review')->name('reviews.store');
            Route::delete('/', [ProductReviewController::class, 'withdraw'])->middleware('throttle:12,1,mm-withdraw')->name('reviews.withdraw');
        });
        Route::get('/account/reviews', [ProductReviewController::class, 'index'])->name('reviews.index');
        Route::get('/account/reviews/{review}', [ProductReviewController::class, 'manage'])->whereNumber('review')->name('reviews.manage');
        Route::post('/product-reviews/{review}/report', [ProductReviewController::class, 'report'])->whereNumber('review')->middleware('throttle:12,1,mm-report-review')->name('reviews.report');
        Route::get('/sell', [MakerController::class, 'index'])->name('sell');
        Route::post('/sell', [MakerController::class, 'apply'])->middleware('throttle:mm-shop-application')->name('apply');
        Route::get('/maker/{id}', [MakerController::class, 'dashboard'])->whereNumber('id')->name('maker.dashboard');
        require __DIR__.'/marketplace-finances.php';
        Route::get('/maker/{id}/start', [\App\Http\Controllers\Marketplace\MakerLaunchGuideController::class, 'show'])->whereNumber('id')->name('maker.guide');
        Route::post('/maker/{id}/start/reminder', [\App\Http\Controllers\Marketplace\MakerLaunchGuideController::class, 'remind'])
            ->whereNumber('id')->middleware('throttle:10,60,mm-maker-reminder')->name('maker.guide.remind');
        Route::get('/maker/{id}/shop-preview', [MakerController::class, 'previewShop'])->whereNumber('id')->name('maker.shop-preview');
        Route::get('/maker/{id}/profile', [\App\Http\Controllers\Marketplace\MakerProfileController::class, 'edit'])->whereNumber('id')->name('maker.profile.edit');
        Route::post('/maker/{id}/profile/person', [\App\Http\Controllers\Marketplace\MakerPersonController::class, 'save'])->whereNumber('id')->middleware('throttle:30,1')->name('maker.profile.person');
        Route::get('/makers/{slug}/person/{key}', [\App\Http\Controllers\Marketplace\MakerPersonController::class, 'show'])->whereUuid('key')->name('person');
        Route::get('/makers/{slug}/person/{key}/photo', [\App\Http\Controllers\Marketplace\MakerPersonController::class, 'photo'])->whereUuid('key')->name('person.photo');
        Route::post('/maker/{id}/profile', [\App\Http\Controllers\Marketplace\MakerProfileController::class, 'save'])->whereNumber('id')->name('maker.profile.save');
        Route::post('/maker/{id}/photos', [\App\Http\Controllers\Marketplace\MakerPhotoController::class, 'store'])->whereNumber('id')->middleware('throttle:16,1,mm-maker-photo')->name('maker.photos.store');
        Route::get('/maker/{id}/photos/{photo}', [\App\Http\Controllers\Marketplace\MakerPhotoController::class, 'preview'])->whereNumber('id')->whereUuid('photo')->name('maker.photos.preview');
        Route::delete('/maker/{id}/photos/{photo}', [\App\Http\Controllers\Marketplace\MakerPhotoController::class, 'destroy'])->whereNumber('id')->whereUuid('photo')->name('maker.photos.destroy');
        Route::post('/maker/{id}/listings', [MakerController::class, 'save'])->name('maker.listings');
        Route::get('/maker/{id}/listings/{listingId}/draft-photo/{file}', [MakerController::class, 'draftPhoto'])
            ->whereNumber(['id', 'listingId'])->where('file', '[A-Za-z0-9]+\.(?:jpe?g|png|webp)')->name('maker.draft-photo');
        Route::get('/maker/{id}/listings/{listingId}/preview', [MakerController::class, 'previewProduct'])
            ->whereNumber(['id', 'listingId'])->name('maker.product-preview');
        Route::post('/maker/{id}/listings/{listingId}/pause', [MakerController::class, 'pause'])->name('maker.pause');
        Route::post('/maker/{id}/rates', [MakerController::class, 'accept'])->name('maker.rates');
        Route::post('/maker/{id}/refund-terms', [\App\Http\Controllers\Marketplace\RefundRecoveryController::class, 'accept'])->name('maker.refund-terms');
        Route::post('/maker/{id}/inventory', [MakerController::class, 'inventory'])->name('maker.inventory');
        Route::post('/maker/{id}/orders/{lineId}', [MakerController::class, 'fulfill'])->middleware('throttle:15,1')->name('maker.fulfill');
        Route::get('/maker/{id}/markets/plan', [\App\Http\Controllers\Marketplace\MakerMarketPlanController::class, 'show'])->whereNumber('id')->name('maker.market-plan');
        Route::post('/maker/{id}/markets/plan', [\App\Http\Controllers\Marketplace\MakerMarketPlanController::class, 'submit'])->whereNumber('id')->middleware('throttle:30,1,mm-maker-market-plan')->name('maker.market-plan.save');
        Route::post('/maker/{id}/markets', [\App\Http\Controllers\Marketplace\MarketController::class, 'apply'])->name('maker.markets');
        Route::post('/maker/{id}/store-links', [\App\Http\Controllers\Marketplace\MarketController::class, 'link'])->name('maker.links');
        Route::post('/maker/{id}/store-links/{linkId}', [\App\Http\Controllers\Marketplace\MarketController::class, 'unlink'])->name('maker.links.remove');
        Route::post('/maker/{id}/details', [\App\Http\Controllers\Marketplace\MarketController::class, 'details'])->name('maker.details');
        Route::post('/maker/{id}/connect', [MakerController::class, 'connect'])->name('maker.connect');
    });
}

Route::middleware(['auth', MarketplaceAppHost::class])->prefix('marketplace')->name('marketplace.workspace.')->group(function (): void {
    Route::match(['get', 'post'], '/organizer-connect/{token}', [\App\Http\Controllers\Marketplace\BoothPaymentController::class, 'connect'])
        ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:15,1')->name('organizer-connect');
    Route::get('/connect/{token}', [WorkspaceController::class, 'show'])->name('connect');
    Route::post('/connect/{token}', [WorkspaceController::class, 'connect'])->name('connect.save');
    Route::get('/workspaces/{id}', [WorkspaceController::class, 'catalog'])->name('catalog');
    Route::post('/workspaces/{id}/video-variants', [\App\Http\Controllers\Marketplace\VideoCatalogController::class, 'shareNative'])->name('video-variants');
    Route::post('/workspaces/{id}/collection', [WorkspaceController::class, 'collection'])->name('collection.share');
    Route::delete('/workspaces/{id}/collection', [WorkspaceController::class, 'collection'])->name('collection.remove');
    Route::post('/workspaces/{id}/import', [WorkspaceController::class, 'import'])->name('import');
    Route::post('/workspaces/{id}/inventory', [WorkspaceController::class, 'allocate'])->name('inventory');
});

Route::middleware(['auth', MarketplaceAppHost::class.':operator'])->prefix('marketplace/operations')->name('marketplace.operator.')->group(function (): void {
    Route::match(['get', 'post'], '/series', [\App\Http\Controllers\Marketplace\MarketSeriesController::class, 'team'])
        ->middleware('throttle:60,1,mm-series-team')->name('series');
    require __DIR__.'/marketplace-label-operations.php';
    Route::match(['get', 'post'], '/markets/{marketId}/design', [\App\Http\Controllers\Marketplace\MarketBrandController::class, 'operator'])
        ->whereNumber('marketId')->middleware('throttle:45,1,mm-admin-design')->name('markets.design');
    Route::match(['get', 'post'], '/venues/{venue}/design', [\App\Http\Controllers\Marketplace\MarketBrandController::class, 'venue'])
        ->where('venue', '[a-z0-9-]+')->middleware('throttle:45,1,mm-venue-design')->name('venues.design');
    Route::match(['get', 'post'], '/tr-makers', [\App\Http\Controllers\Marketplace\TravelersRestRosterController::class, 'index'])
        ->middleware('throttle:60,1,tr-operator-directory')->name('tr.roster');
    Route::post('/tr-makers/access', [\App\Http\Controllers\Marketplace\TravelersRestRosterController::class, 'access'])
        ->middleware('throttle:30,1,tr-manager')->name('tr.access');
    Route::match(['get', 'post'], '/tr-claims', [\App\Http\Controllers\Marketplace\TravelersRestController::class, 'review'])->middleware('throttle:60,1,tr-review')->name('tr.claims');
    Route::post('/tr-import', [\App\Http\Controllers\Marketplace\TravelersRestController::class, 'import'])->middleware('throttle:3,10,tr-import')->name('tr.import');
    Route::get('/sellers', [\App\Http\Controllers\Marketplace\SellerLaunchController::class, 'index'])->name('sellers');
    Route::post('/sellers/{id}', [\App\Http\Controllers\Marketplace\SellerLaunchController::class, 'review'])->whereNumber('id')->name('sellers.review');
    Route::post('/channel-commissions/{receipt}', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'matchFee'])->whereNumber('receipt')->name('commission.match');
    Route::get('/channel-commissions', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'operations'])->name('channel-commissions');
    Route::get('/event-pickup', [\App\Http\Controllers\Marketplace\EventPickupOperations::class, 'index'])->name('pickup');
    Route::post('/event-pickup/lines/{line}/shipping-quote', [\App\Http\Controllers\Marketplace\EventPickupResolutionController::class, 'invoice'])->whereNumber('line')->name('pickup.quote');
    Route::post('/event-pickup/program', [\App\Http\Controllers\Marketplace\EventPickupOperations::class, 'designate'])->name('pickup.program');
    Route::post('/event-pickup/statements', [\App\Http\Controllers\Marketplace\EventPickupOperations::class, 'approve'])->name('pickup.statements');
    Route::post('/event-pickup/statements/{statementId}/refresh', [\App\Http\Controllers\Marketplace\EventPickupOperations::class, 'refresh'])->whereNumber('statementId')->name('pickup.refresh');
    Route::post('/event-pickup/statements/{statementId}/paid', [\App\Http\Controllers\Marketplace\EventPickupOperations::class, 'paid'])->whereNumber('statementId')->name('pickup.paid');
    Route::get('/quality', [\App\Http\Controllers\Marketplace\MakerQualityController::class, 'index'])->name('quality');
    Route::post('/quality/{appeal}', [\App\Http\Controllers\Marketplace\MakerQualityController::class, 'answer'])->whereNumber('appeal')->middleware('throttle:30,1,mm-quality-answer')->name('quality.answer');
    Route::get('/community', [\App\Http\Controllers\Marketplace\CommunityReviewController::class, 'index'])->name('community');
    Route::post('/community/product-reviews/{review}', [ProductReviewController::class, 'decide'])->whereNumber('review')->name('community.product-review');
    Route::post('/community/social-reports/{report}', [\App\Http\Controllers\Marketplace\CommunityReviewController::class, 'resolveReport'])->whereNumber('report')->name('community.social-report');
    Route::get('/community/{entry}/photo', [\App\Http\Controllers\Marketplace\CommunityReviewController::class, 'photo'])->whereNumber('entry')->name('community.photo');
    Route::post('/community/{entry}', [\App\Http\Controllers\Marketplace\CommunityReviewController::class, 'decide'])->whereNumber('entry')->name('community.review');
    Route::get('/barrel-referrals', \App\Http\Controllers\Marketplace\CarolinaBarrelReferralsController::class)->name('referrals');
    Route::get('/support', [\App\Http\Controllers\Marketplace\SupportInboxController::class, 'index'])->name('support');
    Route::get('/support/{messageId}', [\App\Http\Controllers\Marketplace\SupportInboxController::class, 'show'])->whereNumber('messageId')->name('support.show');
    Route::post('/support/{messageId}/read', [\App\Http\Controllers\Marketplace\SupportInboxController::class, 'markRead'])->whereNumber('messageId')->name('support.read');
    Route::post('/support/{messageId}/receipt', [\App\Http\Controllers\Marketplace\SupportInboxController::class, 'receipt'])->whereNumber('messageId')->middleware('throttle:10,1,mm-support-receipt')->name('support.receipt');
    Route::get('/support/{messageId}/media/{sid}', [\App\Http\Controllers\Marketplace\SupportMediaController::class, 'show'])->whereNumber('messageId')->where('sid', '(ME|RE)[a-fA-F0-9]{32}')->name('support.media');
    Route::get('/', [OperatorController::class, 'index'])->name('index');
    Route::get('/accounting.csv', [OperatorController::class, 'accountingCsv'])->middleware('throttle:10,1,mm-accounting')->name('accounting.csv');
    require __DIR__.'/marketplace-campaigns.php';
    require __DIR__.'/marketplace-program-hq.php';
    Route::get('/hq', \App\Http\Controllers\Marketplace\HqController::class)->name('hq');
    Route::controller(\App\Http\Controllers\Marketplace\NightWatchController::class)
        ->prefix('hq/night-watch')->name('hq.watch')->group(function (): void {
            Route::get('/', 'show');
            Route::get('/activity', 'activity')->middleware('throttle:45,1,mm-watch')->name('.activity');
            Route::post('/missions', 'mission')->middleware('throttle:20,1,mm-watch-mission')->name('.mission');
            Route::post('/dot', 'ask')->middleware('throttle:12,1,mm-watch-dot')->name('.ask');
            Route::post('/drafts', 'draft')->middleware('throttle:15,1,mm-watch-draft')->name('.draft');
        });
    Route::get('/hq/return-visits', [\App\Http\Controllers\Marketplace\HqController::class, 'returns'])->name('hq.returns');
    Route::get('/hq/pilot-checks', [\App\Http\Controllers\Marketplace\PilotReviewController::class, 'index'])->name('pilot-checks');
    Route::post('/hq/pilot-checks/{area}/{key}/{stage}', [\App\Http\Controllers\Marketplace\PilotReviewController::class, 'store'])
        ->whereNumber('stage')->middleware('throttle:60,1,mm-pilot-checks')->name('pilot-checks.record');
    Route::get('/pilot', [\App\Http\Controllers\Marketplace\PilotController::class, 'index'])->name('pilot');
    Route::post('/market-messages/{entry}/review', [\App\Http\Controllers\Marketplace\MarketMessagesController::class, 'review'])->whereNumber('entry')->name('market-messages.review');
    Route::post('/pilot', [\App\Http\Controllers\Marketplace\PilotController::class, 'update'])->name('pilot.update');
    Route::post('/stripe-sandbox', [OperatorController::class, 'stripeSandbox'])->middleware('throttle:6,1')->name('stripe-sandbox');
    Route::post('/market-organizers/{assignmentId}', [\App\Http\Controllers\Marketplace\OrganizerController::class, 'review'])->whereNumber('assignmentId')->name('markets.organizers');
    Route::get('/advertising', [\App\Http\Controllers\Marketplace\AdvertisingController::class, 'inbox'])->name('advertising');
    Route::post('/advertising/rehearse', [\App\Http\Controllers\Marketplace\AdvertisingController::class, 'rehearse'])->name('advertising.rehearse');
    Route::post('/advertising/{campaign}', [\App\Http\Controllers\Marketplace\AdvertisingController::class, 'review'])->whereNumber('campaign')->name('advertising.review');
    Route::post('/advertising/{campaign}/proposal', [\App\Http\Controllers\Marketplace\LocalAdController::class, 'propose'])->whereNumber('campaign')->name('advertising.propose');
    Route::post('/advertising/{campaign}/report', [\App\Http\Controllers\Marketplace\AdvertisingController::class, 'report'])->whereNumber('campaign')->name('advertising.report');
    Route::get('/videos', [VideoReviewController::class, 'index'])->name('videos');
    Route::post('/videos/invitations', [VideoReviewController::class, 'invite'])->name('videos.invite');
    Route::get('/videos/{videoId}', [VideoReviewController::class, 'show'])->whereNumber('videoId')->name('videos.show');
    Route::get('/videos/{videoId}/{asset}', [VideoReviewController::class, 'preview'])->whereNumber('videoId')->whereIn('asset', ['film', 'captions', 'poster'])->name('videos.preview');
    Route::post('/videos/{videoId}/costs', [VideoReviewController::class, 'costs'])->whereNumber('videoId')->name('videos.costs');
    Route::post('/videos/{videoId}', [VideoReviewController::class, 'decide'])->whereNumber('videoId')->name('videos.decide');
    Route::get('/makers/{id}', [OperatorController::class, 'makerDetail'])->name('maker.detail');
    Route::post('/makers/{id}/retail-benefit', [\App\Http\Controllers\Marketplace\RetailBenefitController::class, 'update'])->whereNumber('id')->name('maker.retail-benefit');
    Route::post('/markets', [\App\Http\Controllers\Marketplace\MarketController::class, 'save'])->name('markets.save');
    Route::get('/date-requests', [\App\Http\Controllers\Marketplace\OrganizerDatesController::class, 'inbox'])->name('markets.date-requests');
    Route::get('/date-requests/{id}', [\App\Http\Controllers\Marketplace\OrganizerDatesController::class, 'show'])->whereNumber('id')->name('markets.date-request');
    Route::post('/date-requests/{id}/decline', [\App\Http\Controllers\Marketplace\OrganizerDatesController::class, 'decline'])->whereNumber('id')->name('markets.date-request.decline');
    Route::post('/markets/{id}/makers', [\App\Http\Controllers\Marketplace\MarketController::class, 'participant'])->name('markets.makers');
    Route::get('/returns', [\App\Http\Controllers\Marketplace\MakerReturnController::class, 'operations'])->name('returns');
    Route::get('/launch', [\App\Http\Controllers\Marketplace\LaunchController::class, 'show'])->name('launch');
    Route::post('/launch', [\App\Http\Controllers\Marketplace\LaunchController::class, 'activate'])->name('launch.activate');
    Route::post('/launch/announcement', [OpeningController::class, 'update'])->name('launch.announcement');
    Route::post('/launch/receipt', [\App\Http\Controllers\Marketplace\LaunchController::class, 'receipt'])->name('launch.receipt');
    Route::post('/launch/funds', [\App\Http\Controllers\Marketplace\LaunchController::class, 'funds'])->middleware('throttle:3,5,mm-funds-check')->name('launch.funds');
    Route::post('/launch/pause', [\App\Http\Controllers\Marketplace\LaunchController::class, 'pause'])->name('launch.pause');
    Route::post('/settings', [OperatorController::class, 'settings'])->name('settings');
    Route::post('/wallet', [\App\Http\Controllers\Marketplace\WalletController::class, 'connect'])->middleware('throttle:5,10')->name('wallet.connect');
    Route::post('/connection', [OperatorController::class, 'connection'])->middleware('throttle:5,10')->name('connection');
    Route::post('/makers/{id}', [OperatorController::class, 'maker'])->name('maker');
    Route::post('/listings/{id}', [OperatorController::class, 'listing'])->name('listing');
    Route::post('/pickup', [OperatorController::class, 'pickup'])->name('pickup.store');
    Route::post('/rates', [OperatorController::class, 'rate'])->name('rate');
    Route::post('/orders/{id}', [OperatorController::class, 'order'])->name('order');
    Route::post('/refunds/{id}/preview', [OperatorController::class, 'previewRefund'])->name('refund.preview');
    Route::post('/refunds/{id}/recovery', [\App\Http\Controllers\Marketplace\RefundRecoveryController::class, 'resolve'])->name('refund.recovery');
    Route::post('/refunds/{id}', [OperatorController::class, 'refund'])->name('refund');
    Route::post('/statements', [OperatorController::class, 'statement'])->name('statement');
    Route::post('/events/{id}', [OperatorController::class, 'retryEvent'])->name('event.retry');
});

Route::post('/webhooks/marketplace/shopify/{connection}', [ShopifyWebhookController::class, 'receive'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->middleware('throttle:240,1')->name('marketplace.webhook');
Route::post('/webhooks/marketplace/stripe', [\App\Http\Controllers\Marketplace\StripeWebhookController::class, 'receive'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->middleware('throttle:240,1')->name('marketplace.stripe.webhook');
Route::post('/webhooks/marketplace/store-catalog/shopify', \App\Http\Controllers\Marketplace\SelectedCatalogWebhook::class)->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->name('marketplace.selected-catalog.webhook');

Route::post('/webhooks/marketplace/paypal', [\App\Http\Controllers\Marketplace\PayPalWebhookController::class, 'receive'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->middleware('throttle:240,1')->name('marketplace.paypal.webhook');

Route::post('/webhooks/marketplace/channel-orders/shopify', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'webhook'])->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])->name('marketplace.hosted-shopify.webhook');

require __DIR__.'/marketplace-wholesale.php';
require __DIR__.'/marketplace-pickup-reviews.php';
