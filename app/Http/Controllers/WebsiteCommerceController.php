<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\OpensWebsiteSection;
use App\Models\CommerceImportRun;
use App\Models\CommerceSource;
use App\Models\FormSubmission;
use App\Models\IntegrationConnection;
use App\Models\Tenant;
use App\Models\TenantForm;
use App\Models\TenantSite;
use App\Models\WebsiteCollection;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteFulfillmentLocation;
use App\Models\WebsiteOrder;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductVariant;
use App\Models\WebsiteShipment;
use App\Models\WebsiteShippingPackage;
use App\Models\WebsiteShippingRateQuote;
use App\Services\Commerce\CommerceImportService;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteCommerceService;
use App\Services\ManagedWebsite\WebsiteCommerceShippingService;
use App\Services\ManagedWebsite\WebsiteProductCsvService;
use App\Services\ManagedWebsite\WebsiteQuoteAttributionService;
use App\Services\ManagedWebsite\WebsiteRedirects;
use App\Services\ManagedWebsite\WebsiteRewardRedemption;
use App\Services\ManagedWebsite\WebsiteShipmentLifecycleService;
use App\Services\ManagedWebsite\WebsiteShippingAccessService;
use App\Services\ManagedWebsite\WebsiteShippingSetupService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class WebsiteCommerceController extends Controller
{
    use OpensWebsiteSection;

    public function services(Request $request, ManagedWebsiteService $websites): View
    {
        $tenant = $this->tenant($request);
        $site = $this->site($tenant);
        $products = WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->where('product_type', 'quote')->with('variants')->latest()->paginate(25);

        return view('managed-website.services', compact('tenant', 'site', 'products') + ['isEditorEnabled' => $websites->editorEnabledFor($tenant)]);
    }

    public function storeService(Request $request, ManagedWebsiteService $websites, WebsiteCommerceService $commerce): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_unless($websites->editorEnabledFor($tenant), 423, 'Website editing is not enabled for this workspace yet.');
        $commerce->saveProduct($this->site($tenant), $this->serviceData($request));

        return back()->with('status', 'Quote service saved.');
    }

    public function updateService(Request $request, WebsiteProduct $product, ManagedWebsiteService $websites, WebsiteCommerceService $commerce): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_unless((int) $product->tenant_id === (int) $tenant->id && $product->product_type === 'quote', 404);
        abort_unless($websites->editorEnabledFor($tenant), 423, 'Website editing is not enabled for this workspace yet.');
        $commerce->saveProduct($this->site($tenant), $this->serviceData($request) + ['id' => $product->id]);

        return back()->with('status', 'Quote service updated.');
    }

    public function products(Request $request, ManagedWebsiteService $websites, CommerceImportService $imports, WebsiteCommerceShippingService $shipping): View
    {
        $tenant = $this->tenant($request);
        $site = $this->site($tenant);
        $products = WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->with('variants')->latest()->paginate(25);

        return view('managed-website.commerce.index', compact('tenant', 'site', 'products') + ['screen' => 'products', 'isEditorEnabled' => $websites->editorEnabledFor($tenant), 'importsEnabled' => $imports->enabledFor($tenant), 'shippingEnabled' => $shipping->enabledFor($tenant)]);
    }

    public function storeProduct(Request $request, WebsiteCommerceService $commerce): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $site = $this->site($tenant);
        $this->requireCommerce($tenant, $commerce);
        $commerce->saveProduct($site, $this->productData($request));

        return back()->with('status', 'Website product saved.');
    }

    public function updateProduct(Request $request, WebsiteProduct $product, WebsiteCommerceService $commerce): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_unless((int) $product->tenant_id === (int) $tenant->id, 404);
        $this->requireCommerce($tenant, $commerce);
        $commerce->saveProduct($this->site($tenant), $this->productData($request) + ['id' => $product->id]);

        return back()->with('status', 'Website product updated.');
    }

    public function archiveProduct(Request $request, WebsiteProduct $product, WebsiteCommerceService $commerce): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireCommerce($tenant, $commerce);
        $commerce->archiveProduct($this->site($tenant), $product);

        return back()->with('status', 'Product archived. Existing order history was preserved.');
    }

    public function exportProducts(Request $request, WebsiteProductCsvService $csv): StreamedResponse
    {
        $tenant = $this->tenant($request);

        return $csv->export($this->site($tenant));
    }

    public function importProducts(Request $request, WebsiteCommerceService $commerce, WebsiteProductCsvService $csv): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireCommerce($tenant, $commerce);
        $data = $request->validate(['catalog' => ['required', 'file', 'mimes:csv,txt', 'max:10240']]);
        $result = $csv->import($this->site($tenant), $data['catalog']);

        return back()->with('status', "Catalog imported: {$result['created']} created, {$result['updated']} updated.");
    }

    public function customers(Request $request, ManagedWebsiteService $websites, CommerceImportService $imports): View|RedirectResponse
    {
        $tenant = $this->tenant($request);
        $site = $this->websiteSection($request, 'Customers');
        if ($site instanceof RedirectResponse) {
            return $site;
        }
        $customerQuery = (string) ($request->validate(['q' => ['nullable', 'string', 'max:190']])['q'] ?? '');
        $customers = WebsiteCustomer::query()->forTenant($tenant)
            ->withCount(['orders' => fn ($q) => $q->where('tenant_id', $tenant->id)->where('tenant_site_id', $site->id)])
            ->withMax(['orders' => fn ($q) => $q->where('tenant_id', $tenant->id)->where('tenant_site_id', $site->id)], 'created_at')
            ->when(filled($customerQuery), function ($query) use ($customerQuery): void {
                $like = '%'.addcslashes($customerQuery, '%_\\').'%';
                $query->where(function ($customers) use ($like): void {
                    $customers->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->latest()->paginate(25)->withQueryString();

        return view('managed-website.commerce.index', compact('tenant', 'customers', 'customerQuery') + ['site' => $site, 'screen' => 'customers', 'isEditorEnabled' => $websites->editorEnabledFor($tenant), 'importsEnabled' => $imports->enabledFor($tenant)]);
    }

    public function createCustomer(Request $request, WebsiteCommerceService $commerce): View
    {
        $tenant = $this->tenant($request);
        app(\App\Services\ManagedWebsite\WebsiteCatalogService::class)->assertEditor($this->site($tenant), $request->user());

        return view('managed-website.commerce.customer', ['site' => $this->site($tenant), 'customer' => null, 'orders' => collect()]);
    }

    public function showCustomer(Request $request, WebsiteCustomer $customer, WebsiteCommerceService $commerce): View
    {
        $tenant = $this->tenant($request);
        abort_unless((int) $customer->tenant_id === (int) $tenant->id, 404);
        app(\App\Services\ManagedWebsite\WebsiteCatalogService::class)->assertEditor($this->site($tenant), $request->user());
        $site = $this->site($tenant);
        $orders = WebsiteOrder::query()->withoutPosSimulation()->forTenant($tenant)->where('tenant_site_id', $site->id)
            ->where('website_customer_id', $customer->id)->latest()->paginate(20)->withQueryString();
        $canLink = app(\App\Services\Marketing\CustomerCommerceLinkService::class)->canLink($request->user(), $tenant->id);
        $snapshot = $canLink ? app(\App\Services\Marketing\CustomerCommerceSnapshotService::class)->forWebsiteCustomer($customer, $tenant->id) : null;
        $query = trim($request->validate(['profile_search' => 'nullable|string|max:120'])['profile_search'] ?? '');
        $matches = collect();
        if ($canLink && ! $snapshot && mb_strlen($query) >= 2) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query).'%';
            $matches = \App\Models\MarketingProfile::query()->forTenant($tenant)->whereNull('merged_into_profile_id')
                ->where(fn ($q) => $q->whereRaw("first_name LIKE ? ESCAPE '!'", [$like])->orWhereRaw("last_name LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$like])->orWhereRaw("email LIKE ? ESCAPE '!'", [$like]))
                ->orderBy('id')->limit(10)->get(['id', 'first_name', 'last_name', 'email', 'phone']);
        }

        return view('managed-website.commerce.customer', compact('site', 'customer', 'orders', 'canLink', 'snapshot', 'query', 'matches'));
    }

    public function storeCustomer(Request $request, WebsiteCommerceService $commerce, WebsiteQuoteAttributionService $quotes): RedirectResponse
    {
        $tenant = $this->tenant($request);
        app(\App\Services\ManagedWebsite\WebsiteCatalogService::class)->assertEditor($this->site($tenant), $request->user());
        $customer = WebsiteCustomer::query()->create($this->customerData($request) + ['tenant_id' => $tenant->id, 'status' => 'active']);
        $quotes->link($customer);

        return redirect()->route('managed-website.customers.show', $customer)->with('status', 'Website customer saved.');
    }

    public function updateCustomer(Request $request, WebsiteCustomer $customer, WebsiteCommerceService $commerce, WebsiteQuoteAttributionService $quotes): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_unless((int) $customer->tenant_id === (int) $tenant->id, 404);
        app(\App\Services\ManagedWebsite\WebsiteCatalogService::class)->assertEditor($this->site($tenant), $request->user());
        $customer->update($this->customerData($request));
        $quotes->link($customer->fresh());

        return back()->with('status', 'Website customer updated.');
    }

    public function orders(Request $request, ManagedWebsiteService $websites, CommerceImportService $imports): View|RedirectResponse
    {
        $tenant = $this->tenant($request);
        $site = $this->websiteSection($request, 'Orders');
        if ($site instanceof RedirectResponse) {
            return $site;
        }
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:64'], 'payment' => ['nullable', 'string', 'max:32'], 'fulfillment' => ['nullable', 'string', 'max:32'], 'shipment' => ['nullable', 'string', 'max:32'], 'source' => ['nullable', 'string', 'max:32'], 'risk' => ['nullable', 'string', 'max:32'], 'review' => ['nullable', 'string', 'max:32'], 'exception' => ['nullable', 'string', 'max:32']]);
        $orders = WebsiteOrder::query()->withoutPosSimulation()->forTenant($tenant)->with('lines', 'shipments')
            ->when(filled($filters['q'] ?? null), fn ($query) => $query->where('number', 'like', '%'.addcslashes((string) $filters['q'], '%_\\').'%'))
            ->when(filled($filters['payment'] ?? null), fn ($query) => $query->where('payment_status', $filters['payment']))
            ->when(filled($filters['fulfillment'] ?? null), fn ($query) => $query->where('fulfillment_status', $filters['fulfillment']))
            ->when(filled($filters['shipment'] ?? null), fn ($query) => $query->whereHas('shipments', fn ($shipments) => $shipments->where('status', $filters['shipment'])))
            ->when(filled($filters['source'] ?? null), fn ($query) => $query->where('source', $filters['source']))
            ->when(filled($filters['risk'] ?? null), fn ($query) => $query->where('risk_status', $filters['risk']))
            ->when(filled($filters['review'] ?? null), fn ($query) => $query->where('review_status', $filters['review']))
            ->when(filled($filters['exception'] ?? null), fn ($query) => $query->where('exception_status', $filters['exception']))
            ->latest()->paginate(25)->withQueryString();

        return view('managed-website.commerce.index', compact('tenant', 'orders', 'filters') + ['site' => $site, 'screen' => 'orders', 'isEditorEnabled' => $websites->editorEnabledFor($tenant), 'importsEnabled' => $imports->enabledFor($tenant)]);
    }

    public function createOrder(Request $request, WebsiteCommerceService $commerce): View
    {
        $tenant = $this->tenant($request);
        $this->requireCommerce($tenant, $commerce);
        $site = $this->site($tenant);
        $customers = WebsiteCustomer::query()->forTenant($tenant)->orderBy('first_name')->limit(200)->get();
        $variants = WebsiteProductVariant::query()->forTenant($tenant)->with('product')
            ->whereHas('product', fn ($query) => $query->where('tenant_site_id', $site->id)->where('status', 'active')->where('product_type', '!=', 'quote'))
            ->where('is_available', true)->orderBy('id')->get();

        return view('managed-website.commerce.draft-order', compact('site', 'customers', 'variants'));
    }

    public function storeDraftOrder(Request $request, WebsiteCommerceService $commerce): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $this->requireCommerce($tenant, $commerce);
        $data = $request->validate([
            'website_customer_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:190'],
            'customer_email' => ['nullable', 'email:rfc,dns', 'max:190'],
            'customer_phone' => ['nullable', 'string', 'max:80'],
            'website_product_variant_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'fulfillment_method' => ['required', 'in:ship,pickup,local_delivery'],
            'note' => ['nullable', 'string', 'max:4000'],
        ]);
        $customer = filled($data['website_customer_id'] ?? null)
            ? WebsiteCustomer::query()->forTenant($tenant)->findOrFail((int) $data['website_customer_id'])
            : null;
        abort_if($customer === null && blank($data['customer_name'] ?? null) && blank($data['customer_email'] ?? null), 422, 'Choose a customer or add a name or email for this draft.');
        $data['customer'] = $customer;
        $order = $commerce->createDraftOrder($this->site($tenant), $data, $request->user());

        return redirect()->route('managed-website.orders.show', $order)->with('status', 'Draft order saved. Nothing has been charged, reserved, shipped, or sent.');
    }

    public function showOrder(Request $request, WebsiteOrder $order, WebsiteCommerceService $commerce): View
    {
        $order->assertNotPosSimulation();
        $tenant = $this->tenant($request);
        abort_unless((int) $order->tenant_id === (int) $tenant->id, 404);
        $order->load(['lines', 'payments', 'fulfillments.lines', 'shipments.events', 'events']);

        $nativePayments = $order->payments->filter(fn ($payment) => $payment->provider === 'stripe' && data_get($payment->metadata, 'checkout_version') === 1);
        $pendingRefunds = $nativePayments->flatMap(function ($payment) {
            return collect((array) data_get($payment->metadata, 'refunds', []))
                ->reject(fn ($operation) => in_array($operation['status'] ?? '', ['succeeded', 'failed', 'canceled'], true))
                ->map(fn ($operation, $requestId) => $operation + ['request_id' => $requestId,
                    'can_retry' => isset($operation['provider_id']) || now()->timestamp - (int) ($operation['requested_at'] ?? 0) < 23 * 3600])
                ->values();
        });
        $refundableCents = max(0, $order->total_cents - $order->refunded_cents - $pendingRefunds->sum('amount_cents'));
        $walletPayment = $order->payments->firstWhere('provider', 'shop_pay');
        $walletAttempt = $walletPayment ? app(\App\Services\ManagedWebsite\WebsiteShopPayCheckoutService::class)->attempt($walletPayment) : null;
        $walletMerchant = $walletAttempt ? app(\App\Services\ManagedWebsite\WebsiteShopPayCheckoutService::class)->merchant($walletAttempt) : null;
        $walletAdminUrl = $walletAttempt?->shopify_order_id
            ? 'https://'.$walletMerchant->shop_domain.'/admin/orders/'.Str::afterLast($walletAttempt->shopify_order_id, '/') : null;
        if ($walletPayment) {
            $refundableCents = 0; // Wallet refunds belong to their original store.
        }

        return view('managed-website.commerce.order', compact('tenant', 'order', 'pendingRefunds', 'refundableCents', 'walletPayment', 'walletAdminUrl') + [
            'shippingInstructions' => app(\App\Services\ManagedWebsite\WebsiteShippingInstructionsService::class)->forOrder($order),
            'canManageOrders' => $commerce->enabledFor($tenant), 'canServicePayments' => $nativePayments->isNotEmpty() || $walletPayment !== null,
            'canManageShipping' => app(WebsiteShippingAccessService::class)->canManage($tenant, $request->user()),
            'shippingEnabled' => app(WebsiteCommerceShippingService::class)->rolloutEnabledFor($tenant),
        ]);
    }

    public function fulfill(Request $request, WebsiteOrder $order, WebsiteCommerceService $commerce): RedirectResponse
    {
        $order->assertNotPosSimulation();
        $tenant = $this->tenant($request);
        abort_unless((int) $order->tenant_id === (int) $tenant->id, 404);
        $this->requireCommerce($tenant, $commerce);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000'], 'step' => ['sometimes', 'in:prepare,complete']]);
        $prepare = ($data['step'] ?? 'complete') === 'prepare';
        $saved = $commerce->fulfill($order, $request->user(), (string) ($data['note'] ?? ''), $prepare);

        return back()->with('status', $prepare ? ($saved->fulfillment_status === 'ready_for_pickup' ? 'Ready for pickup.' : 'Out for delivery.') : 'Order marked fulfilled.');
    }

    public function printOrder(Request $request, WebsiteOrder $order, WebsiteCommerceService $commerce)
    {
        $order->assertNotPosSimulation();
        $tenant = $this->tenant($request);
        abort_unless((int) $order->tenant_id === (int) $tenant->id && (int) $order->tenant_site_id === (int) $this->site($tenant)->id, 404);
        $document = $request->validate(['document' => ['required', 'in:invoice,packing-slip']])['document'];
        abort_if($document === 'invoice' && ! app(\App\Services\Tenancy\TenantFinancialAccess::class)->allows($request->user(), $tenant), 403);
        $order->load('lines');

        return response()->view('managed-website.commerce.print-order', compact('tenant', 'order', 'document'))
            ->header('Cache-Control', 'private, no-store, max-age=0')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function cancel(Request $request, WebsiteOrder $order, WebsiteCommerceService $commerce): RedirectResponse
    {
        $order->assertNotPosSimulation();
        $tenant = $this->tenant($request);
        abort_unless((int) $order->tenant_id === (int) $tenant->id, 404);
        $reason = (string) ($request->validate(['reason' => ['nullable', 'string', 'max:1000']])['reason'] ?? '');
        $commerce->cancel($order, $request->user(), $reason);

        return back()->with('status', 'Order cancelled and active stock reservations released.');
    }

    public function refund(Request $request, WebsiteOrder $order, WebsiteCommerceService $commerce): RedirectResponse
    {
        $order->assertNotPosSimulation();
        $tenant = $this->tenant($request);
        abort_unless((int) $order->tenant_id === (int) $tenant->id, 404);
        $data = $request->validate(['payment_id' => ['nullable', 'integer'], 'request_id' => ['required', 'uuid'], 'amount' => ['required', 'decimal:0,2', 'min:0.01', 'max:1000000'], 'reason' => ['nullable', 'string', 'max:1000']]);
        $commerce->refund($order, $request->user(), app(\App\Services\ManagedWebsite\WebsiteCatalogService::class)->cents($data['amount']), (string) ($data['reason'] ?? ''), $data['request_id'], isset($data['payment_id']) ? (int) $data['payment_id'] : null);

        return back()->with('status', 'Refund submitted to Stripe.');
    }

    public function checkRefunds(Request $request, WebsiteOrder $order): RedirectResponse
    {
        $order->assertNotPosSimulation();
        $tenant = $this->tenant($request);
        abort_unless((int) $order->tenant_id === (int) $tenant->id, 404);
        if ($wallet = $order->payments()->forTenantId($tenant->id)->where('provider', 'shop_pay')->first()) {
            app(\App\Services\ManagedWebsite\WebsiteShopPayCheckoutService::class)->reconcile($wallet);

            return back()->with('status', 'Original Shop Pay payment and refund status checked.');
        }
        $payments = $order->payments()->forTenantId($tenant->id)->where('provider', 'stripe')
            ->whereIn('metadata->checkout_version', [1, 2])->where('metadata->paid_confirmed', true)->get();
        abort_if($payments->isEmpty(), 404);
        foreach ($payments as $payment) {
            app(\App\Services\ManagedWebsite\WebsitePaymentService::class)->reconcileRefunds($payment);
        }

        return back()->with('status', 'Refund status checked with Stripe.');
    }

    public function addOrderNote(Request $request, WebsiteOrder $order, WebsiteCommerceService $commerce): RedirectResponse
    {
        $order->assertNotPosSimulation();
        $tenant = $this->tenant($request);
        abort_unless((int) $order->tenant_id === (int) $tenant->id, 404);
        $commerce->addNote($order, $request->user(), (string) $request->validate(['note' => ['required', 'string', 'max:4000']])['note']);

        return back()->with('status', 'Staff note added.');
    }

    public function purchaseLabel(Request $request, WebsiteOrder $order, WebsiteCommerceShippingService $shipping): RedirectResponse
    {
        $order->assertNotPosSimulation();
        $tenant = $this->tenant($request);
        abort_unless((int) $order->tenant_id === (int) $tenant->id, 404);
        $quoteId = (int) $request->validate(['shipping_rate_quote_id' => ['required', 'integer']])['shipping_rate_quote_id'];
        $quote = app(\App\Services\ManagedWebsite\WebsiteShippingPlanService::class)->quoteForOrder($order, $quoteId);
        $shipment = $this->carrierAction(fn () => $shipping->purchaseLabel($order, $quote, $request->user()));

        return back()->with('status', data_get($shipment->parcel, '_native.buy_state') === 'purchased'
            ? 'Label purchased'.($shipment->tracking_number ? ' — tracking '.$shipment->tracking_number : '.')
            : 'Postage is not confirmed. Check or resume the saved attempt before preparing another label.');
    }

    public function voidLabel(Request $request, WebsiteShipment $shipment, WebsiteCommerceShippingService $shipping): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_unless((int) $shipment->tenant_id === (int) $tenant->id, 404);
        $request->validate(['confirm_unused' => ['required', 'accepted']]);
        $shipment = $this->carrierAction(fn () => $shipping->voidLabel($shipment, $request->user()));

        $refund = data_get($shipment->parcel, '_native.refund_state');
        if (! in_array($refund, ['submitted', 'refunded'], true)) {
            return back()->withErrors(['shipping' => 'The carrier has not confirmed the refund. Leave the label unused and check the shipment.']);
        }

        return back()->with('status', $refund === 'refunded' ? 'Postage refunded.' : 'Unused-label refund requested.');
    }

    public function reconcileShipment(Request $request, WebsiteShipment $shipment, WebsiteShipmentLifecycleService $lifecycle): RedirectResponse
    {
        $this->authorizeShipment($request, $shipment);
        $this->carrierAction(fn () => $lifecycle->reconcile($shipment));

        return back()->with('status', 'Shipment checked with the original carrier account.');
    }

    public function packShipment(Request $request, WebsiteShipment $shipment, WebsiteShipmentLifecycleService $lifecycle): RedirectResponse
    {
        $this->authorizeShipment($request, $shipment);
        $this->carrierAction(fn () => $lifecycle->pack($shipment, $request->user()));

        return back()->with('status', 'Package marked packed. Carrier handoff is recorded separately.');
    }

    public function resumePostage(Request $request, WebsiteShipment $shipment, WebsiteShipmentLifecycleService $lifecycle): RedirectResponse
    {
        $this->authorizeShipment($request, $shipment);
        $shipment = $this->carrierAction(fn () => $lifecycle->resumePurchase($shipment, $request->user()));

        return back()->with('status', data_get($shipment->parcel, '_native.buy_state') === 'purchased'
            ? 'The saved postage purchase is confirmed.' : 'The saved postage purchase still needs review. No replacement was purchased.');
    }

    public function handoffShipment(Request $request, WebsiteShipment $shipment, WebsiteShipmentLifecycleService $lifecycle): RedirectResponse
    {
        $this->authorizeShipment($request, $shipment);
        $request->validate(['confirm_handoff' => ['required', 'accepted']]);
        $this->carrierAction(fn () => $lifecycle->handoff($shipment, $request->user()));

        return back()->with('status', 'Carrier handoff recorded.');
    }

    public function prepareReplacement(Request $request, WebsiteShipment $shipment, WebsiteShipmentLifecycleService $lifecycle): RedirectResponse
    {
        $this->authorizeShipment($request, $shipment);
        $request->validate(['confirm_retired_label' => ['required', 'accepted']]);
        $replacement = $this->carrierAction(fn () => $lifecycle->prepareReplacement($shipment, $request->user(), true), 'Replacement rates could not be confirmed. Review the order before buying postage.');
        if (data_get($replacement->parcel, '_native.buy_state') !== 'approval_required') {
            return back()->withErrors(['shipping' => 'Review the saved replacement before requesting more postage.']);
        }

        return back()->with('status', 'Replacement rates prepared. Review and approve the separate postage cost before purchase.');
    }

    public function approveReplacement(Request $request, WebsiteShipment $shipment, WebsiteShipmentLifecycleService $lifecycle): RedirectResponse
    {
        $this->authorizeShipment($request, $shipment);
        $data = $request->validate(['rate_id' => ['required', 'string', 'max:190'], 'cost_cents' => ['required', 'integer', 'min:0', 'max:10000000'], 'confirm_cost' => ['required', 'accepted']]);
        $this->carrierAction(fn () => $lifecycle->approveReplacement($shipment, $data['rate_id'], (int) $data['cost_cents'], $request->user()));

        return back()->with('status', 'Replacement postage submitted. Check the saved purchase status before printing.');
    }

    /** A timed-out request can still buy postage. Recover from the saved attempt instead of resubmitting. */
    private function carrierAction(callable $action, string $message = 'Carrier status is unconfirmed. Use Check shipment before using a label or buying postage.'): WebsiteShipment
    {
        try {
            return $action();
        } catch (ConnectionException|HttpExceptionInterface $e) {
            if ($e instanceof HttpExceptionInterface && ! in_array($e->getStatusCode(), [502, 503, 504], true)) {
                throw $e;
            }

            throw ValidationException::withMessages(['shipping' => $message]);
        }
    }

    private function authorizeShipment(Request $request, WebsiteShipment $shipment): void
    {
        $tenant = $this->tenant($request);
        abort_unless($shipment->tenant_id === $tenant->id && $shipment->provider === 'easypost', 404);
        app(WebsiteShippingAccessService::class)->assertCanManage($tenant, $request->user());
    }

    public function shippingSettings(Request $request, WebsiteCommerceShippingService $shipping): View
    {
        $tenant = $this->tenant($request);
        $site = $this->site($tenant);
        $shippingEnabled = $shipping->enabledFor($tenant);
        $locations = WebsiteFulfillmentLocation::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->latest('is_default')->get();
        $packages = WebsiteShippingPackage::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->latest('is_default')->get();
        $request->validate(['package' => ['nullable', 'integer', 'min:1'], 'location' => ['nullable', 'integer', 'min:1']]);
        $editingPackage = $request->filled('package') ? $packages->firstWhere('id', (int) $request->query('package')) : null;
        $editingLocation = $request->filled('location') ? $locations->firstWhere('id', (int) $request->query('location')) : null;
        abort_if(($request->filled('package') && ! $editingPackage) || ($request->filled('location') && ! $editingLocation), 404);

        app(\App\Services\ManagedWebsite\WebsiteCatalogService::class)->assertEditor($site, $request->user());
        $variants = WebsiteProductVariant::query()->forTenant($tenant)->where('is_available', true)->whereHas('product', fn ($query) => $query->where('tenant_site_id', $site->id)->where('product_type', 'physical')->where('status', '!=', 'archived'))->with('product')->orderBy('website_product_id')->get();
        $canManageShipping = app(WebsiteShippingAccessService::class)->canManage($tenant, $request->user());
        $shippingHealth = $canManageShipping ? app(\App\Services\ManagedWebsite\WebsiteShippingHealthService::class)->forSite($site) : null;

        return view('managed-website.commerce.shipping', compact('tenant', 'site', 'locations', 'packages', 'variants', 'shippingEnabled', 'canManageShipping', 'shippingHealth', 'editingPackage', 'editingLocation'));
    }

    public function saveFulfillmentLocation(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        app(WebsiteShippingSetupService::class)->saveLocation($this->site($tenant), $request->all(), $request->user());

        return back()->with('status', 'Pickup / ship-from location saved.');
    }

    public function saveShippingPackage(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        app(WebsiteShippingAccessService::class)->assertCanManage($tenant, $request->user());
        app(WebsiteShippingSetupService::class)->savePackage($this->site($tenant), $request->all(), $request->user());

        return back()->with('status', 'Package preset saved.');
    }

    public function saveShippingPolicy(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        app(WebsiteShippingAccessService::class)->assertCanManage($tenant, $request->user());
        app(WebsiteShippingSetupService::class)->savePolicy($this->site($tenant), $request->all(), $request->user());

        return back()->with('status', 'Shipping services and mode saved.');
    }

    public function shippingPresetStatus(Request $request, string $kind, int $preset): RedirectResponse
    {
        $data = $request->validate(['active' => ['required', 'boolean']]);
        app(WebsiteShippingSetupService::class)->setActive($this->site($this->tenant($request)), $kind, $preset, (bool) $data['active'], $request->user());

        return back()->with('status', 'Shipping preset updated. Existing order and shipment evidence is retained.');
    }

    public function imports(Request $request, CommerceImportService $imports): View
    {
        $tenant = $this->tenant($request);
        abort_unless($imports->enabledFor($tenant), 423, 'Connected commerce imports are not enabled for this workspace.');
        $connections = IntegrationConnection::query()->forTenant($tenant)->whereIn('provider', CommerceSource::PROVIDERS)->orderBy('provider')->get();
        $runs = CommerceImportRun::query()->forTenant($tenant)->with('source', 'events')->latest()->limit(12)->get();

        $providerCapabilities = collect(CommerceSource::PROVIDERS)->mapWithKeys(fn (string $provider) => [$provider => $imports->capabilities($provider)])->all();

        return view('managed-website.commerce.imports', compact('tenant', 'connections', 'runs', 'providerCapabilities'));
    }

    public function createImportDryRun(Request $request, CommerceImportService $imports): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $data = $request->validate([
            'provider' => ['required', 'in:shopify,woocommerce,squarespace,wix'],
            'resources' => ['required', 'array', 'min:1'],
            'resources.*' => ['string', 'in:catalog,inventory,customers,orders,fulfillment,content,consent'],
            'integration_connection_id' => ['nullable', 'integer'],
        ]);
        $connection = filled($data['integration_connection_id'] ?? null) ? IntegrationConnection::query()->forTenant($tenant)->findOrFail((int) $data['integration_connection_id']) : null;
        $run = $imports->createDryRun($tenant, $request->user(), $data['provider'], $data['resources'], $connection);

        return redirect()->route('managed-website.commerce.imports')->with('status', "Mapping report #{$run->id} created. No source data was changed.");
    }

    public function shop(Request $request, ManagedWebsiteService $websites): View|RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $publicSettings = $site->publishedSiteVersion?->settings ?? $site->settings;
        $isSawyer = data_get($publicSettings, 'theme_key') === 'sawyer-naturals';
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'collection' => ['nullable', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'], 'category' => ['nullable', 'string', 'max:160'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $search = trim((string) ($filters['q'] ?? ''));
        $category = $isSawyer ? (string) ($filters['category'] ?? 'all') : 'all';
        $collection = (string) ($filters['collection'] ?? '');
        $collectionQuery = WebsiteCollection::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->where('status', 'active');
        $selectedCollection = $collection !== '' ? (clone $collectionQuery)->where('handle', $collection)->first() : null;
        if ($collection !== '' && ! $selectedCollection) {
            $moved = (clone $collectionQuery)->whereJsonContains('seo->handle_history', $collection)->firstOrFail();

            return redirect()->to('/shop?'.http_build_query(['collection' => $moved->handle] + $filters + WebsiteRedirects::campaign($request)), 301);
        }
        $collections = $collectionQuery->orderBy('title')->limit(100)->get();
        if ($selectedCollection && ! $collections->contains('id', $selectedCollection->id)) {
            $collections->push($selectedCollection);
        }
        $query = WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->where('status', 'active')
            ->when(data_get($publicSettings, 'domain_choice') === 'everbranch_subdomain', fn ($query) => $query->where('product_type', 'quote'))
            ->with(['variants' => fn ($query) => $query->where('tenant_id', $tenant->id)->withActiveHolds()]);
        if ($selectedCollection) {
            $query->whereHas('collections', fn ($query) => $query->where('website_collections.id', $selectedCollection->id)->where('website_collections.tenant_id', $tenant->id)->where('tenant_site_id', $site->id)->where('status', 'active'));
            $query->orderBy(\Illuminate\Support\Facades\DB::table('website_collection_products')->select('position')
                ->whereColumn('website_product_id', 'website_products.id')->where('website_collection_id', $selectedCollection->id)->where('tenant_id', $tenant->id)->limit(1));
        }
        if ($search !== '') {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->where(fn ($query) => $query->whereRaw("title LIKE ? ESCAPE '!'", [$like])->orWhereRaw("description LIKE ? ESCAPE '!'", [$like])
                ->orWhereHas('variants', fn ($query) => $query->where('tenant_id', $tenant->id)->whereRaw("sku LIKE ? ESCAPE '!'", [$like])));
        }
        if ($isSawyer && $category !== 'all') {
            // Preserve Sawyer's existing category metadata and URLs. Native
            // collections remain their own explicit membership relationship.
            $query->whereJsonContains('service_details->categories', $category);
        }
        $products = $query->orderBy('id')->paginate(24)->withQueryString();

        return view('managed-website.shop', compact('tenant', 'site', 'products', 'category', 'search', 'collection', 'collections', 'selectedCollection') + [
            'storeSettings' => $publicSettings,
            'storefront' => app(\App\Services\ManagedWebsite\WebsiteStorefrontPresentation::class)->capabilities($site, $request),
            'retailCards' => app(\App\Services\ManagedWebsite\WebsiteStorefrontPresentation::class)->cards($site),
        ]);
    }

    public function showProduct(Request $request, string $handle, ManagedWebsiteService $websites): View|RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $publicSettings = $site->publishedSiteVersion?->settings ?? $site->settings;
        $catalog = WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->where('status', 'active')
            ->when(data_get($publicSettings, 'domain_choice') === 'everbranch_subdomain', fn ($query) => $query->where('product_type', 'quote'))
            ->with(['variants' => fn ($query) => $query->where('tenant_id', $tenant->id)->withActiveHolds()]);
        $product = (clone $catalog)->where('handle', $handle)->first();
        if (! $product) {
            $moved = $catalog->whereJsonContains('service_details->handle_history', $handle)->first();
            if (! $moved) {
                $path = app(WebsiteRedirects::class)->published($site, '/products/'.$handle);
                abort_unless($path, 404);

                return redirect()->to(WebsiteRedirects::url($request, $path, $site), 301);
            }
            $variant = $request->query('variant');
            abort_if($variant !== null && (! is_string($variant) || ! ctype_digit($variant) || ! $moved->variants->contains('id', (int) $variant)), 404);

            return redirect()->to(WebsiteRedirects::url($request, '/products/'.rawurlencode($moved->handle).($variant !== null ? '?variant='.(int) $variant : '')), 301);
        }
        $input = $request->validate(['variant' => ['nullable', 'integer', 'min:1']]);
        $variantChoices = $product->variants->map(function (WebsiteProductVariant $variant) use ($product): array {
            $maximum = $variant->storefrontMaximum($product->track_inventory);
            $available = $maximum > 0;

            return ['id' => $variant->id, 'title' => $variant->title, 'price' => '$'.number_format($variant->price_cents / 100, 2),
                'compare_price' => $variant->compare_at_price_cents > $variant->price_cents ? '$'.number_format($variant->compare_at_price_cents / 100, 2) : '',
                'available' => $available, 'availability' => $available ? 'In stock' : 'Currently unavailable',
                'maximum' => $maximum,
                'action' => route('managed-website.store.cart.items.store', ['variant' => $variant])];
        });
        $selectedVariant = isset($input['variant']) ? $variantChoices->firstWhere('id', (int) $input['variant'])
            : ($variantChoices->firstWhere('available', true) ?? $variantChoices->first());
        abort_if(isset($input['variant']) && ! $selectedVariant, 404);
        $storefront = app(\App\Services\ManagedWebsite\WebsiteStorefrontPresentation::class)->capabilities($site, $request);
        $quoteRequestAllowed = ! $storefront['custom_host'];
        $cartEnabled = $storefront['can_cart'];
        $checkoutReady = $storefront['checkout_ready'];
        $contactPublished = $site->pages()->where('tenant_id', $tenant->id)->where('slug', 'contact')
            ->whereHas('publishedVersion', fn ($query) => $query->where('tenant_id', $tenant->id)->where('tenant_site_id', $site->id)->where('status', 'published'))->exists();
        $contactEmail = (string) data_get($publicSettings, 'business_contact.email', '');
        $contactUrl = $contactPublished ? '/contact' : (filter_var($contactEmail, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$contactEmail : null);

        return view('managed-website.product', compact('tenant', 'site', 'product', 'variantChoices', 'selectedVariant', 'cartEnabled', 'checkoutReady', 'quoteRequestAllowed', 'contactUrl', 'storefront') + ['storeSettings' => $publicSettings]);
    }

    public function cart(Request $request, ManagedWebsiteService $websites, WebsiteCommerceService $commerce, WebsiteCommerceShippingService $shipping): View
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $this->requireCommerce($tenant, $commerce);
        $cart = $commerce->cartFor($site, $request->session()->get($this->cartSessionKey($site)));
        $request->session()->put($this->cartSessionKey($site), $cart->token);

        $launch = app(\App\Services\ManagedWebsite\StoreReadiness::class);
        $fulfillmentMethods = $launch->methods($site);
        // Legacy Sawyer shops offer parcel shipping only. Store plans use the merchant's saved methods.
        if (data_get($site->publishedSiteVersion?->settings ?? $site->settings, 'theme_key') === 'sawyer-naturals' && ! $launch->isStore($tenant)) {
            $fulfillmentMethods = ['ship'];
        }
        $attempt = app(\App\Services\ManagedWebsite\WebsiteCheckoutService::class)->activePayment($cart);
        $ready = $commerce->checkoutReadiness($tenant, $attempt)['ready'];
        $redemption = app(WebsiteRewardRedemption::class);

        return view('managed-website.cart', compact('site', 'cart', 'fulfillmentMethods') + [
            'checkoutAttempt' => $attempt,
            'shippingEnabled' => in_array('ship', $fulfillmentMethods, true) && $shipping->enabledFor($tenant) && $cart->loadMissing('items.variant.product')->items->contains(fn ($item) => $item->variant?->product?->product_type === 'physical'),
            'checkoutReady' => $ready,
            'verifyToResume' => $attempt && ! $redemption->mayResume($site, $attempt, $request->session()),
            'rewardOffer' => ! $attempt && $ready ? $redemption->quote($site, $cart, $request->session()) : null,
            'requiresFreight' => $cart->loadMissing('items.variant.product')->items->contains(fn ($item) => $item->variant?->product?->product_type === 'physical' && data_get($item->variant?->options, 'shipping_mode', 'parcel') !== 'parcel'),
            'shopPayReady' => app(\App\Services\ManagedWebsite\ShopPayWalletConnectionService::class)->availableFor($tenant, $site, $attempt),
            'missingShippingWeights' => app(\App\Services\ManagedWebsite\WebsiteShippingReadinessService::class)->missingCartWeights($cart),
        ]);
    }

    public function requestQuote(Request $request, string $handle, ManagedWebsiteService $websites): RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $product = WebsiteProduct::query()->forTenant($tenant)->where('tenant_site_id', $site->id)->where('handle', $handle)->where('product_type', 'quote')->where('status', 'active')->firstOrFail();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'], 'email' => ['required', 'email:rfc', 'max:190'],
            'phone' => ['required', 'string', 'max:80'], 'service_address' => ['required', 'string', 'max:500'], 'service_needed' => ['required', 'string', 'max:500'], 'message' => ['required', 'string', 'max:4000'], 'website' => ['nullable', 'max:0'],
        ]);
        $form = TenantForm::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'managed-website-quote'],
            ['name' => 'Website quote request', 'status' => 'active', 'channel' => 'website', 'schema' => ['name', 'email', 'phone', 'service_address', 'service_needed', 'message'], 'settings' => ['managed_website_quote' => true]]
        );
        FormSubmission::query()->create([
            'tenant_id' => $tenant->id, 'tenant_form_id' => $form->id, 'status' => 'submitted', 'source' => 'managed_website_quote',
            'source_key' => 'managed-website-quote-'.Str::uuid(), 'submitted_at' => now(), 'submitter_name' => $data['name'], 'submitter_email' => $data['email'], 'submitter_phone' => $data['phone'] ?? null,
            'payload' => ['service_address' => $data['service_address'], 'service_needed' => $data['service_needed'], 'message' => $data['message']], 'normalized_payload' => ['website_product_id' => $product->id, 'tenant_site_id' => $site->id],
        ]);

        return back()->with('quote_status', 'Thanks — your quote request was received.');
    }

    public function addCartItem(Request $request, WebsiteProductVariant $variant, ManagedWebsiteService $websites, WebsiteCommerceService $commerce): RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $this->assertNewRetailOrderAllowed($site);
        $this->requireCommerce($tenant, $commerce);
        abort_unless((int) $variant->tenant_id === (int) $tenant->id && $variant->product?->tenant_site_id === $site->id, 404);
        $selection = $request->validate(['product_id' => ['nullable', 'integer', 'min:1']]);
        abort_if(isset($selection['product_id']) && (int) $selection['product_id'] !== (int) $variant->website_product_id, 404);
        $cart = $commerce->cartFor($site, $request->session()->get($this->cartSessionKey($site)));
        $quantity = (int) ($request->validate(['quantity' => ['nullable', 'integer', 'min:1', 'max:20']])['quantity'] ?? 1);
        $cart = $commerce->addToCart($cart, $variant->load('product'), $quantity);
        $request->session()->put($this->cartSessionKey($site), $cart->token);

        return redirect()->route('managed-website.store.cart')->with('cart_status', 'Added to cart.');
    }

    public function updateCartItem(Request $request, int $item, ManagedWebsiteService $websites, WebsiteCommerceService $commerce): RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $this->requireCommerce($tenant, $commerce);
        $cart = $commerce->cartFor($site, $request->session()->get($this->cartSessionKey($site)));
        $quantity = (int) $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:20']])['quantity'];
        $commerce->setCartQuantity($cart, $item, $quantity);

        return redirect()->route('managed-website.store.cart')->with('cart_status', 'Bag updated.');
    }

    public function checkout(Request $request, ManagedWebsiteService $websites, WebsiteCommerceService $commerce): RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $this->assertNewRetailOrderAllowed($site);
        $this->requireCommerce($tenant, $commerce);
        $cart = $commerce->cartFor($site, $request->session()->get($this->cartSessionKey($site)));
        $data = $request->validate([
            'payment_provider' => ['nullable', 'in:stripe,shop_pay'],
            'reward_quote' => ['nullable', 'string', 'size:64', 'prohibited_if:payment_provider,shop_pay'],
            'name' => ['required', 'string', 'max:190'], 'email' => ['required', 'email:rfc,dns', 'max:190'], 'phone' => ['nullable', 'string', 'max:80'],
            'fulfillment_method' => ['required', 'in:ship,pickup,local_delivery'], 'shipping_rate_quote_id' => ['nullable', 'integer', 'required_if:fulfillment_method,ship'],
            'shipping_address' => ['nullable', 'array', 'required_if:fulfillment_method,ship,local_delivery'], 'shipping_address.name' => ['nullable', 'string', 'max:190'], 'shipping_address.street1' => ['nullable', 'string', 'max:190'], 'shipping_address.street2' => ['nullable', 'string', 'max:190'], 'shipping_address.city' => ['nullable', 'string', 'max:120'], 'shipping_address.state' => ['nullable', 'string', 'size:2'], 'shipping_address.zip' => ['nullable', 'string', 'max:10'], 'shipping_address.country' => ['nullable', 'string', 'size:2'], 'shipping_address.residential' => ['sometimes', 'boolean'], 'shipping_address.phone' => ['nullable', 'string', 'max:40'],
            'preferred_at' => ['nullable', 'string', 'max:80'], 'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'reward_quote.prohibited_if' => 'Choose card checkout to use reward credit, or clear the credit selection to continue with Shop Pay.',
        ]);
        $result = app(\App\Services\ManagedWebsite\WebsiteCheckoutService::class)->begin($cart, $data + ['first_name' => Str::before($data['name'], ' '), 'last_name' => Str::after($data['name'], ' ')], route('managed-website.store.success'), route('managed-website.store.cart'), $data['payment_provider'] ?? 'stripe', $request->session());

        return redirect()->away($result['url']);
    }

    public function resumeCheckout(Request $request, ManagedWebsiteService $websites, WebsiteCommerceService $commerce): RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $this->requireCommerce($tenant, $commerce);
        $cart = \App\Models\WebsiteCart::query()->forTenantId($tenant->id)->where('tenant_site_id', $site->id)
            ->where('token', (string) $request->session()->get($this->cartSessionKey($site)))->where('status', 'active')->firstOrFail();
        $checkout = app(\App\Services\ManagedWebsite\WebsiteCheckoutService::class);
        $payment = $checkout->activePayment($cart);
        abort_unless($payment, 422, 'No open checkout was found.');
        app(WebsiteRewardRedemption::class)->assertShopper($site, $payment, $request->session());
        if ($payment->provider === 'shop_pay') {
            if (app(\App\Services\ManagedWebsite\StoreReadiness::class)->isStore($tenant)) {
                abort_unless($commerce->checkoutReadiness($tenant, $payment)['ready'], 423, 'Website checkout is not ready.');
            }

            return redirect(app(\App\Services\ManagedWebsite\WebsiteShopPayCheckoutService::class)->url($payment));
        }
        abort_unless($commerce->checkoutReadiness($tenant, $payment)['ready'], 423, 'Website checkout is not ready.');
        abort_if(in_array($payment->status, ['paid_review', 'payment_review'], true), 422, 'This payment needs staff review. Contact the store.');
        abort_unless($tenant->paymentAccount()->value('provider_account_id') === data_get($payment->metadata, 'account_id'), 423, 'The merchant payment account changed. Contact the store.');

        return redirect()->away($checkout->ensureSession($payment)['url']);
    }

    public function cancelCheckout(Request $request, ManagedWebsiteService $websites, WebsiteCommerceService $commerce): RedirectResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $this->requireCommerce($tenant, $commerce);
        $cart = \App\Models\WebsiteCart::query()->forTenantId($tenant->id)->where('tenant_site_id', $site->id)
            ->where('token', (string) $request->session()->get($this->cartSessionKey($site)))->where('status', 'active')->firstOrFail();
        $checkout = app(\App\Services\ManagedWebsite\WebsiteCheckoutService::class);
        $payment = $checkout->activePayment($cart);
        abort_unless($payment, 422, 'No open checkout was found.');
        app(WebsiteRewardRedemption::class)->assertShopper($site, $payment, $request->session());
        $checkout->cancelPayment($payment);

        return redirect()->route('managed-website.store.cart')->with('cart_status', 'Checkout cancelled. You can update your cart.');
    }

    public function success(Request $request, ManagedWebsiteService $websites): \Illuminate\Http\Response
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $token = $request->query('token');
        $number = $request->query('order');
        abort_unless(is_string($token) && preg_match('/^[A-Za-z0-9]{56}$/D', $token) && is_string($number) && strlen($number) <= 190, 404);
        $order = WebsiteOrder::query()->withoutPosSimulation()->forTenant($tenant)->where('tenant_site_id', $site->id)->where('number', $number)->where('lookup_token', $token)->with('lines', 'shipments')->firstOrFail();
        abort_unless(hash_equals((string) $order->lookup_token, $token), 404);

        return response()->view('managed-website.order', compact('site', 'order'))->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function webhook(Request $request, WebsiteCommerceService $commerce): JsonResponse
    {
        $payload = $request->getContent();
        $signature = (string) $request->header('Stripe-Signature');
        abort_unless($this->validSignature($payload, $signature), 400, 'Invalid webhook signature.');
        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            abort(400, 'Invalid webhook payload.');
        }
        abort_unless(is_array($event), 400, 'Invalid webhook payload.');
        $commerce->processStripeEvent($event);

        return response()->json(['received' => true]);
    }

    public function shippingRates(Request $request, ManagedWebsiteService $websites, WebsiteCommerceService $commerce, WebsiteCommerceShippingService $shipping): JsonResponse
    {
        [$tenant, $site] = $this->publicSite($request, $websites);
        $this->requireCommerce($tenant, $commerce);
        $launch = app(\App\Services\ManagedWebsite\StoreReadiness::class);
        abort_unless(in_array('ship', $launch->methods($site), true), 423);
        abort_if(($launch->isStore($tenant) || \App\Services\ManagedWebsite\WebsiteCommerceRollout::restricted()) && ! $commerce->checkoutReadiness($tenant)['ready'], 423, 'Website checkout is not ready.');
        $cart = $commerce->cartFor($site, $request->session()->get($this->cartSessionKey($site)));
        $data = $request->validate(['shipping_address' => ['required', 'array'], 'shipping_address.name' => ['required', 'string', 'max:190'], 'shipping_address.street1' => ['required', 'string', 'max:190'], 'shipping_address.street2' => ['nullable', 'string', 'max:190'], 'shipping_address.city' => ['required', 'string', 'max:120'], 'shipping_address.state' => ['required', 'string', 'size:2'], 'shipping_address.zip' => ['required', 'string', 'max:10'], 'shipping_address.country' => ['required', 'string', 'size:2'], 'shipping_address.residential' => ['sometimes', 'boolean'], 'shipping_address.phone' => ['nullable', 'string', 'max:40']]);
        try {
            $quotes = $shipping->quote($cart, $data['shipping_address']);
        } catch (ConnectionException) {
            return response()->json(['message' => 'Shipping rates are temporarily unavailable. Try again in a moment.'], 503);
        }

        return response()->json(['quotes' => collect($quotes)->map(fn (WebsiteShippingRateQuote $quote) => ['id' => $quote->id, 'carrier' => $quote->carrier, 'service' => $quote->service, 'amount_cents' => app(\App\Services\ManagedWebsite\WebsiteShippingPolicyService::class)->quoteCharge($quote), 'currency' => $quote->currency, 'delivery_days' => $quote->delivery_days, 'expires_at' => $quote->expires_at->toIso8601String(), 'mode' => data_get($quote->parcel, '_shipping_plan.mode')])->values()]);
    }

    public function shippingWebhook(Request $request, WebsiteCommerceShippingService $shipping): JsonResponse
    {
        app(WebsiteShipmentLifecycleService::class)->ingest($request->getContent(), $request->headers->all(), $request->method(), $request->getPathInfo());

        return response()->json(['received' => true]);
    }

    private function productData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'], 'product_type' => ['required', 'in:physical,service,quote'], 'description' => ['nullable', 'string', 'max:8000'],
            'status' => ['required', 'in:draft,active,archived'], 'price' => ['required', 'numeric', 'min:0', 'max:1000000'], 'wholesale_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'], 'compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'variant_title' => ['nullable', 'string', 'max:190'], 'sku' => ['nullable', 'string', 'max:120'], 'track_inventory' => ['nullable', 'boolean'], 'inventory_quantity' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'is_available' => ['nullable', 'boolean'],
            'shipping_weight_ounces' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'shipping_length_inches' => ['nullable', 'integer', 'min:1', 'max:1000'], 'shipping_width_inches' => ['nullable', 'integer', 'min:1', 'max:1000'], 'shipping_height_inches' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'shipping_mode' => ['nullable', 'in:parcel,ltl'],
            'image_url' => ['nullable', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filter_var($value, FILTER_VALIDATE_URL) === false && preg_match('#^/images/[a-z0-9/_~.-]+$#i', (string) $value) !== 1) {
                    $fail('Enter an HTTPS image URL or a hosted image path.');
                }
            }],
            'service_details' => ['nullable', 'array'], 'seo_title' => ['nullable', 'string', 'max:190'], 'seo_description' => ['nullable', 'string', 'max:320'],
        ]);

        $data['media'] = filled($data['image_url'] ?? null) ? [$data['image_url']] : [];

        return $data;
    }

    /** @return array<string,mixed> */
    private function serviceData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'], 'description' => ['nullable', 'string', 'max:8000'], 'status' => ['required', 'in:draft,active'],
        ]);

        return $data + ['product_type' => 'quote', 'price' => '0', 'track_inventory' => false, 'is_available' => true];
    }

    /** @return array<string,string> */
    private function customerData(Request $request): array
    {
        return $request->validate([
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:190', \Illuminate\Validation\Rule::unique('website_customers', 'email')->where('tenant_id', $this->tenant($request)->id)->ignore($request->route('customer')?->id)],
            'phone' => ['nullable', 'string', 'max:80'],
        ]);
    }

    /** @return array{Tenant,TenantSite} */
    private function publicSite(Request $request, ManagedWebsiteService $websites): array
    {
        $tenant = $request->attributes->get('host_tenant');
        abort_unless($tenant instanceof Tenant, 404);
        $payload = $websites->publicPage($tenant, '');
        abort_unless($payload !== null, 404);
        abort_unless($websites->publicHostAllowed($payload['site'], $request->getHost()), 404);

        return [$tenant, $payload['site']];
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->attributes->get('current_tenant');
        abort_unless($tenant instanceof Tenant, 403);

        return $tenant;
    }

    private function site(Tenant $tenant): TenantSite
    {
        return TenantSite::query()->forTenant($tenant)->firstOrFail();
    }

    private function requireCommerce(Tenant $tenant, WebsiteCommerceService $commerce): void
    {
        abort_unless($commerce->enabledFor($tenant), 423, 'Website Commerce is not enabled for this workspace yet.');
    }

    private function assertNewRetailOrderAllowed(TenantSite $site): void
    {
        // Keep the existing quote-only address policy on direct POSTs too.
        // Retained cart review, checkout recovery and cancellation stay separate.
        abort_if(data_get($site->publishedSiteVersion?->settings ?? $site->settings, 'domain_choice') === 'everbranch_subdomain', 404);
    }

    private function cartSessionKey(TenantSite $site): string
    {
        return 'website_cart_'.$site->id;
    }

    private function validSignature(string $payload, string $header): bool
    {
        $event = json_decode($payload, true);
        $secret = trim((string) config(is_array($event) && array_key_exists('account', $event)
            ? 'managed_website.stripe_connect_webhook_secret' : 'managed_website.stripe_webhook_secret'));
        if ($secret === '' || ! preg_match('/(?:^|,)\s*t=(\d+)(?:,|$)/', $header, $timestamp) || abs(now()->timestamp - (int) $timestamp[1]) > 300) {
            return false;
        }
        preg_match_all('/(?:^|,)\s*v1=([a-f0-9]{64})(?=,|$)/i', $header, $signatures);
        $expected = hash_hmac('sha256', $timestamp[1].'.'.$payload, $secret);
        foreach ($signatures[1] as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
