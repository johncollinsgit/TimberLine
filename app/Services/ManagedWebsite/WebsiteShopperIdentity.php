<?php

namespace App\Services\ManagedWebsite;

use App\Models\MarketingIdentityReview;
use App\Models\MarketingProfileLink;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteCustomer;
use App\Models\WebsiteOrder;
use App\Services\Marketing\CanonicalMarketingProfileResolver;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;

/** A sign-in and a reviewed association are identity evidence only. No earning or consent is implied. */
final class WebsiteShopperIdentity
{
    public function verified(Session $session, TenantSite $site, WebsiteCustomer $customer, string $address): void
    {
        $this->forget($session, $site);
        if (! app(StoreReadiness::class)->isStore($site->tenant) || $customer->tenant_id !== $site->tenant_id
            || $this->digest($address) !== $this->digest($customer->email)) {
            return;
        }
        $session->put('website_verification_'.$site->id, [
            'tenant_id' => $site->tenant_id, 'site_id' => $site->id, 'customer_id' => $customer->id,
            'email_digest' => $this->digest($address), 'verified_at' => now()->toIso8601String(),
        ]);
    }

    public function forget(Session $session, TenantSite $site): void
    {
        $session->forget('website_verification_'.$site->id);
    }

    public function shopper(Request $request, TenantSite $site, bool $lock = false): ?WebsiteCustomer
    {
        if (! $request->hasSession()) {
            return null;
        }

        return $this->verifiedCustomer($request->session(), $site, $lock);
    }

    public function verifiedCustomer(Session $session, TenantSite $site, bool $lock = false): ?WebsiteCustomer
    {
        $id = $session->get('website_shopper_'.$site->id);
        $proof = $session->get('website_verification_'.$site->id);
        if (! is_int($id) || $id < 1 || ! is_array($proof) || ($proof['tenant_id'] ?? null) !== $site->tenant_id
            || ($proof['site_id'] ?? null) !== $site->id || ($proof['customer_id'] ?? null) !== $id
            || empty($proof['verified_at']) || ! app(StoreReadiness::class)->isStore($site->tenant)) {
            return null;
        }
        $customer = WebsiteCustomer::query()->forTenantId($site->tenant_id)->where('status', 'active')
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($id);

        return $customer && ($proof['email_digest'] ?? null) === $this->digest($customer->email) ? $customer : null;
    }

    /** Called inside the new order transaction, never on a retry of an existing payment. */
    public function checkoutEvidence(Session $session, TenantSite $site, WebsiteCustomer $customer, string $address): array
    {
        $proof = $session->get('website_verification_'.$site->id);
        if (! is_array($proof) || ($proof['tenant_id'] ?? null) !== $site->tenant_id || ($proof['site_id'] ?? null) !== $site->id
            || ($proof['customer_id'] ?? null) !== $customer->id || $session->get('website_shopper_'.$site->id) !== $customer->id
            || $customer->tenant_id !== $site->tenant_id || $customer->status !== 'active' || empty($proof['verified_at'])
            || ($proof['email_digest'] ?? null) !== $this->digest($address) || $proof['email_digest'] !== $this->digest($customer->email)) {
            return [];
        }
        $association = $this->reviewedAssociation($site->tenant_id, $customer);

        return $association ? ['reviewed_identity' => $association + [
            'site_id' => $site->id, 'verified_at' => $proof['verified_at'],
        ]] : [];
    }

    /** Only an unchanged, previously verified association can identify the original wallet. */
    public function matchesOrder(WebsiteOrder $order, array $evidence): bool
    {
        if (($evidence['tenant_id'] ?? null) !== $order->tenant_id || ($evidence['site_id'] ?? null) !== $order->tenant_site_id
            || ($evidence['customer_id'] ?? null) !== $order->website_customer_id || empty($evidence['verified_at'])) {
            return false;
        }
        $customer = WebsiteCustomer::query()->forTenantId($order->tenant_id)->where('status', 'active')
            ->lockForUpdate()->find($order->website_customer_id);
        if (! $customer || $this->digest($customer->email) !== $this->digest((string) data_get($order->customer_snapshot, 'email'))) {
            return false;
        }
        $association = $this->reviewedAssociation($order->tenant_id, $customer);
        if (! $association || collect($association)->contains(fn ($value, $key) => ($evidence[$key] ?? null) !== $value)) {
            return false;
        }

        return ! MarketingProfileLink::query()->forTenantId($order->tenant_id)->where('source_type', 'website_order')
            ->where('source_id', (string) $order->id)->where('marketing_profile_id', '!=', $association['profile_id'])
            ->lockForUpdate()->exists();
    }

    private function reviewedAssociation(int $tenant, WebsiteCustomer $customer): array
    {
        $links = MarketingProfileLink::query()->forTenantId($tenant)->where('source_type', 'website_customer')
            ->where('source_id', (string) $customer->id)->limit(2)->lockForUpdate()->get();
        $link = $links->first();
        if ($links->count() !== 1 || $link->match_method !== 'owner_reviewed_commerce'
            || data_get($link->source_meta, 'purpose') !== 'customer_purchase_history') {
            return [];
        }
        $reviewer = User::query()->where('is_active', true)->find(data_get($link->source_meta, 'reviewed_by'));
        if (! $reviewer?->tenants()->whereKey($tenant)->wherePivot('membership_active', true)->wherePivot('role', 'owner')->exists()) {
            return [];
        }
        $review = MarketingIdentityReview::query()->where('status', 'resolved')->where('source_type', 'website_customer')
            ->where('source_id', (string) $customer->id)->where('proposed_marketing_profile_id', $link->marketing_profile_id)
            ->where('reviewed_by', $reviewer->id)->whereNotNull('reviewed_at')
            ->where('payload->tenant_id', $tenant)->where('payload->link_id', $link->id)
            ->where('payload->action', 'link_customer_commerce_source')->first();
        $profile = app(CanonicalMarketingProfileResolver::class)->lockedById($tenant, (int) $link->marketing_profile_id);
        if (! $review || ! $profile || $profile->id !== (int) $link->marketing_profile_id) {
            return [];
        }

        return [
            'tenant_id' => $tenant, 'customer_id' => $customer->id,
            'profile_id' => $profile->id, 'link_id' => $link->id, 'review_id' => $review->id,
            'reviewed_at' => $review->reviewed_at->toIso8601String(),
        ];
    }

    private function digest(string $address): string
    {
        return hash_hmac('sha256', strtolower(trim($address)), (string) config('app.key'));
    }
}
