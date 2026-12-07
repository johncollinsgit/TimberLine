<?php

namespace App\Services\Marketplace;

use App\Models\FormSubmission;
use App\Models\TenantSite;
use App\Models\WebsiteOrder;
use App\Models\WebsitePayment;
use App\Services\ManagedWebsite\ConnectedWebsiteService;
use Illuminate\Pagination\LengthAwarePaginator;

class CarolinaBarrelReferrals
{
    public const CODE = 'markets-and-makers';

    private const PRODUCTS = ['lift-barrel', 'convertible-lift-barrel-bar'];

    public function report(): LengthAwarePaginator
    {
        $site = TenantSite::whereHas('tenant', fn ($query) => $query->where('slug', ConnectedWebsiteService::SLUG))
            ->where('settings->connected_renderer', ConnectedWebsiteService::RENDERER)->first();

        if (! $site) {
            return new LengthAwarePaginator([], 0, 25);
        }

        $leads = FormSubmission::forTenantId($site->tenant_id)
            ->where('source', 'managed_website_quote')->whereLike('source_key', 'connected:%')
            ->where('metadata->site_id', $site->id)->where('metadata->renderer', ConnectedWebsiteService::RENDERER)
            ->where('normalized_payload->type', 'quote')->where('normalized_payload->affiliateCode', self::CODE)
            ->whereIn('normalized_payload->productSlug', self::PRODUCTS)
            ->select(['id', 'submitted_at', 'normalized_payload->quantity as quantity', 'normalized_payload->productSlug as product'])
            ->latest('id')->paginate(25);

        if ($leads->isEmpty()) {
            return $leads;
        }

        // The invoice holds the authoritative link in encrypted data. The inquiry's editable
        // latest-draft pointer can be overwritten when staff create a replacement or split order.
        $orders = WebsiteOrder::forTenantId($site->tenant_id)->where('tenant_site_id', $site->id)
            ->whereIn('source', ['staff_quote', 'staff_draft_invoice']);
        $inquiryIds = $leads->getCollection()->keyBy('id');
        $links = [];
        foreach ((clone $orders)->select(['id', 'service_request'])->lazyById(200) as $header) {
            $leadId = data_get($header->service_request, 'invoice.quote_request_id');
            if ($leadId && $inquiryIds->has($leadId)) {
                $links[$header->id] = $leadId;
            }
        }

        $perInquiry = [];
        foreach ($orders->whereKey(array_keys($links))->with([
            'lines' => fn ($query) => $query->forTenantId($site->tenant_id),
            'payments' => fn ($query) => $query->forTenantId($site->tenant_id),
        ])->orderBy('id')->get() as $order) {
            $lead = $inquiryIds->get($links[$order->id]);
            // Re-check the source if a draft was revised between the two queries.
            if ((int) data_get($order->service_request, 'invoice.quote_request_id') === $lead->id) {
                $perInquiry[$lead->id][] = $this->reconcile($order, $lead);
            }
        }

        return $leads->through(function ($lead) use ($perInquiry) {
            $orders = $perInquiry[$lead->id] ?? [];
            $quantity = max(0, min(100, (int) $lead->quantity));
            $reconciled = collect($orders)->contains(fn ($order) => $order['state'] !== 'Draft');

            return [
                'id' => $lead->id, 'submitted_at' => $lead->submitted_at, 'product' => $lead->product,
                'requested' => $quantity, 'orders' => $orders,
                'estimate_cents' => $reconciled ? array_sum(array_column($orders, 'estimate_cents')) : $quantity * $this->rate(),
                'payable_cents' => array_sum(array_column($orders, 'payable_cents')),
            ];
        });
    }

    public function rate(): int
    {
        return (int) config('marketplace_barrel_referrals.unit_rate_cents');
    }

    public function agreementConfirmed(): bool
    {
        $terms = config('marketplace_barrel_referrals');
        $date = (string) ($terms['effective_on'] ?? '');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return filled($terms['agreement_reference'] ?? null) && $parsed && $parsed->format('Y-m-d') === $date
            && is_int($terms['return_window_days']) && $terms['return_window_days'] >= 0 && $this->rate() > 0;
    }

    private function reconcile(WebsiteOrder $order, FormSubmission $lead): array
    {
        $units = $order->lines->filter(fn ($line) => $line->product_type === 'physical'
            && $line->unit_price_cents > 0 && $line->quantity > 0
            && in_array(data_get($line->snapshot, 'product_handle'), self::PRODUCTS, true))->sum('quantity');
        $issued = filled(data_get($order->service_request, 'invoice.issued_at'));
        $estimated = $issued ? $units * $this->rate() : 0;
        $payable = 0;
        $state = 'Draft';
        if ($order->cancelled_at || in_array($order->order_status, ['cancelled', 'canceled'], true)) {
            $state = 'Cancelled';
            $estimated = 0;
        } elseif ($order->payment_status === 'refunded' || ($order->total_cents > 0 && $order->refunded_cents >= $order->total_cents)) {
            $state = 'Refunded';
            $estimated = 0;
        } elseif ($order->refunded_cents > 0 || $order->payment_status === 'partially_refunded' || $order->payments->contains(
            fn ($payment) => collect(data_get($payment->metadata, 'refunds', []))->contains(
                fn ($refund) => ! in_array($refund['status'] ?? null, ['failed', 'canceled'], true)
            )
        )) {
            $state = 'Refund under review';
            $estimated = 0;
        } elseif ($issued) {
            [$state, $payable] = $this->issuedState($order, $lead, $units);
            if ($state === 'No qualifying sale') {
                $estimated = 0;
            }
        }

        return ['number' => $order->number, 'state' => $state, 'issued_units' => $issued ? $units : null,
            'estimate_cents' => $estimated, 'payable_cents' => $payable];
    }

    private function issuedState(WebsiteOrder $order, FormSubmission $lead, int $units): array
    {
        if (! $units || $order->currency !== 'usd' || $order->total_cents <= 0) {
            return ['No qualifying sale', 0];
        }
        if ($order->source === 'staff_quote' && ! data_get($order->service_request, 'invoice.accepted_at')) {
            return ['Quote issued', 0];
        }
        if ($order->payment_status !== 'paid' || ! $order->paid_at) {
            return ['Awaiting full payment', 0];
        }
        // Only verified live receipts establish payment. Unsupported tenders stay available for review.
        $live = $order->payments->filter(fn (WebsitePayment $payment) => $payment->provider === 'stripe'
            && $payment->currency === 'usd' && $payment->status === 'paid' && filled($payment->provider_payment_intent_id)
            && data_get($payment->metadata, 'checkout_version') === 2 && data_get($payment->metadata, 'livemode') === true
            && data_get($payment->metadata, 'paid_confirmed') === true)->unique('provider_payment_intent_id');
        if ($live->sum('amount_cents') !== $order->total_cents) {
            return ['Payment evidence under review', 0];
        }
        if ($order->fulfillment_status !== 'fulfilled' || ! $order->fulfilled_at) {
            return ['Awaiting fulfillment', 0];
        }
        if (! $this->agreementConfirmed() || ! $lead->submitted_at
            || $lead->submitted_at->toDateString() < config('marketplace_barrel_referrals.effective_on')) {
            return ['Awaiting applicable agreement', 0];
        }
        if ($order->fulfilled_at->copy()->addDays(config('marketplace_barrel_referrals.return_window_days'))->isFuture()) {
            return ['Return window open', 0];
        }

        return ['Payable', $units * $this->rate()];
    }
}
