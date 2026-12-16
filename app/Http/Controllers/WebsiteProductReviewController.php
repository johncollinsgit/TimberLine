<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteProduct;
use App\Models\WebsiteProductReview;
use App\Services\ManagedWebsite\ManagedWebsiteService;
use App\Services\ManagedWebsite\WebsiteProductReviews;
use App\Services\ManagedWebsite\WebsiteShopperIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class WebsiteProductReviewController extends Controller
{
    public function __construct(private readonly WebsiteProductReviews $reviews, private readonly ManagedWebsiteService $websites) {}

    public function store(Request $request, string $handle): RedirectResponse
    {
        $tenant = $request->attributes->get('host_tenant');
        abort_unless($tenant instanceof Tenant, 404);
        $site = $this->websites->publicPage($tenant, '')['site'] ?? null;
        abort_unless($site && $this->reviews->nativeHost($site, $request) && $this->reviews->enabled($site), 404);
        $input = $request->validateWithBag('review', [
            'rating' => 'required|integer|between:1,5', 'body' => 'required|string|min:3|max:2000',
        ]);
        DB::transaction(function () use ($request, $site, $handle, $input) {
            $site = TenantSite::query()->forTenantId($site->tenant_id)->where('status', 'published')
                ->where('public_enabled', true)->lockForUpdate()->findOrFail($site->id);
            $product = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                ->where('handle', $handle)->where('status', 'active')->where('product_type', 'physical')->firstOrFail();
            $customer = app(WebsiteShopperIdentity::class)->shopper($request, $site, true);
            abort_unless($customer, 403);
            $order = $this->reviews->purchase($site, $product, $customer, lock: true);
            abort_unless($order, 403);
            if ($this->reviews->forSite($site)->where('website_customer_id', $customer->id)->where('website_product_id', $product->id)->exists()) {
                throw ValidationException::withMessages(['body' => 'You already submitted a review for this product.'])->errorBag('review');
            }
            WebsiteProductReview::query()->create([
                'tenant_id' => $site->tenant_id, 'tenant_site_id' => $site->id, 'website_product_id' => $product->id,
                'website_customer_id' => $customer->id, 'website_order_id' => $order->id, 'rating' => $input['rating'], 'body' => trim($input['body']),
            ]);
        });

        return redirect()->route('managed-website.store.products.show', ['handle' => $handle])->withFragment('product-reviews');
    }

    private function merchant(Request $request): TenantSite
    {
        $tenant = $request->attributes->get('current_tenant');
        $actor = $request->user();
        abort_unless($tenant instanceof Tenant && $actor?->is_active && $actor->hasVerifiedEmail()
            && $actor->tenants()->whereKey($tenant->id)->wherePivot('membership_active', true)->wherePivot('role', 'owner')->exists(), 403);
        $site = TenantSite::query()->forTenant($tenant)->firstOrFail();
        abort_unless($this->reviews->enabled($site) && $this->websites->editorEnabledFor($tenant), 403);

        return $site;
    }

    public function index(Request $request): View
    {
        $site = $this->merchant($request);
        $status = $request->validate(['status' => 'sometimes|in:pending,published,hidden'])['status'] ?? 'pending';
        $reviews = $this->reviews->forSite($site)->where('status', $status)->latest('id')
            ->with(['product' => fn ($query) => $query->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)])
            ->paginate(20)->withQueryString();

        return view('managed-website.review-queue', compact('site', 'reviews', 'status'));
    }

    public function moderate(Request $request, int $review): RedirectResponse
    {
        $site = $this->merchant($request);
        $input = $request->validate(['decision' => 'required|in:published,hidden', 'expected' => 'required|in:pending,published,hidden']);
        DB::transaction(function () use ($site, $review, $input, $request) {
            $item = $this->reviews->forSite($site)->lockForUpdate()->findOrFail($review);
            if ($item->status !== $input['expected'] || $item->status === $input['decision']) {
                throw ValidationException::withMessages(['decision' => 'This review has changed. Refresh and check its status.']);
            }
            if ($input['decision'] === 'published') {
                $product = WebsiteProduct::query()->forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
                    ->where('status', 'active')->where('product_type', 'physical')->find($item->website_product_id);
                $customer = WebsiteCustomer::query()->forTenantId($site->tenant_id)->where('status', 'active')->find($item->website_customer_id);
                if (! $product || ! $customer || ! $this->reviews->purchase($site, $product, $customer, $item->website_order_id, true)) {
                    throw ValidationException::withMessages(['decision' => 'The product or verified purchase is no longer eligible. You can hide this review.']);
                }
            }
            $item->forceFill(['status' => $input['decision'], 'moderated_by' => $request->user()->id, 'moderated_at' => now()])->save();
            $this->websites->recordEvent($site, null, $request->user(), 'product_review.'.$item->status, ['review_id' => $item->id]);
        });

        return redirect()->route('managed-website.store-reviews.index', ['tenant' => $site->tenant->slug, 'status' => $input['expected']])
            ->with('status', $input['decision'] === 'published' ? 'Review published.' : 'Review hidden.');
    }
}
