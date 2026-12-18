<?php

namespace App\Services\ManagedWebsite;

use App\Jobs\SendWebsiteOrderNotification;
use App\Models\Tenant;
use App\Models\TenantSite;
use App\Models\User;
use App\Models\WebsiteOrder;
use App\Models\WebsiteOrderEvent;
use App\Models\WebsiteOrderNotification;
use App\Models\WebsiteShipment;
use App\Services\Billing\SelfServiceWebsiteCollectionAccess;
use App\Services\Tenancy\TenantModuleAccessResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** A durable, native-only outbox. Acceptance is not proof of inbox delivery. */
class WebsiteOrderNotificationService
{
    private const HANDOFF = [
        'ready_for_pickup' => ['Ready for pickup', 'Your order is ready for pickup. Please bring your order number.'],
        'out_for_delivery' => ['Out for delivery', 'Your order is out for local delivery.'],
        'picked_up' => ['Pickup complete', 'The store marked your order as picked up. Contact the store if this seems incorrect.'],
        'local_delivered' => ['Delivery complete', 'The store marked your order as delivered. Contact the store if you need help.'],
    ];

    private const COPY = [
        ...self::HANDOFF,
        'invoice_payment' => ['Invoice payment received', 'Your payment has been received against your invoice. Open your private invoice to review the receipt and any remaining balance.'],
        'confirmed' => ['Order confirmed', 'Your payment is confirmed. We will update you when your order is ready or on its way.'],
        'refund_confirmed' => ['Refund confirmed', 'Your refund is confirmed. Open your private order link for the latest refund and order details.'],
        'payment_review' => ['Your order needs review', 'The store is reviewing your order. Please contact the store before trying another payment.'],
        'preparing' => ['Preparing your package', 'A shipping label is ready. Your package has not yet been handed to the carrier.'],
        'shipped' => ['Your package is on its way', 'Your package has been handed to the carrier. Follow its progress using your private order link.'],
        'delivered' => ['Your package was delivered', 'The carrier reports that your package was delivered. Contact the store if you need help.'],
        'exception' => ['Your delivery needs attention', 'There is an update affecting your delivery. Check your order for the latest status or contact the store.'],
        'label_updated' => ['Your shipping information changed', 'The store updated the shipping label for your order. Your private order page has the current information.'],
    ];

    public static function handoffMessage(WebsiteOrder $order): ?string
    {
        return self::HANDOFF[$order->localUpdateKind()][1] ?? null;
    }

    /** Called inside the transaction that accepts a real order/shipment transition. */
    public function record(WebsiteOrder $order, string $transitionKey, string $kind, ?WebsiteShipment $shipment = null, ?int $refundCents = null): void
    {
        if (! in_array($order->source, ['native', 'staff_quote', 'staff_draft_invoice'], true)) {
            return;
        }
        $order->assertNotPosSimulation();
        if (DB::transactionLevel() < 1 || ! isset(self::COPY[$kind]) || trim($transitionKey) === '') {
            throw new \LogicException('Native order notifications require a supported accepted transition transaction.');
        }
        $order = WebsiteOrder::query()->withoutPosSimulation()->forTenantId($order->tenant_id)->with('lines')->findOrFail($order->id);
        if (isset(self::HANDOFF[$kind]) && ($shipment !== null || $order->localUpdateKind() !== $kind)) {
            throw new \LogicException('The order must match the accepted local fulfillment update.');
        }
        if ($kind === 'refund_confirmed' && ($refundCents === null || $refundCents < 1 || $refundCents > $order->refunded_cents
            || ! in_array($order->payment_status, ['partially_refunded', 'refunded'], true))) {
            throw new \LogicException('A refund receipt requires an accepted confirmed refund.');
        }
        if ($shipment) {
            $shipment = WebsiteShipment::query()->forTenantId($order->tenant_id)->where('website_order_id', $order->id)->findOrFail($shipment->id);
        }
        $key = hash('sha256', json_encode([$order->id, $shipment?->id, $kind, $transitionKey], JSON_THROW_ON_ERROR));
        if (WebsiteOrderNotification::query()->forTenantId($order->tenant_id)->where('transition_key', $key)->exists()) {
            return;
        }
        $tenant = Tenant::query()->findOrFail($order->tenant_id);
        $readiness = $this->readiness($tenant);
        $recipient = trim((string) data_get($order->customer_snapshot, 'email'));
        $validRecipient = filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false && ! preg_match('/[\r\n]/', $recipient);
        $validToken = preg_match('/^[A-Za-z0-9]{56}$/', (string) $order->lookup_token) === 1;
        $brand = $this->oneLine($tenant->brandProfile?->display_name ?: $tenant->name);
        $liftReceipt = $kind === 'invoice_payment' && in_array($order->source, ['staff_quote', 'staff_draft_invoice'], true)
            && filled(data_get($order->service_request, 'invoice.issued_at')) && $tenant->slug === ConnectedWebsiteService::SLUG
            && app(ConnectedWebsiteService::class)->connected(TenantSite::forTenantId($tenant->id)->find($order->tenant_site_id));
        [$heading, $message] = self::COPY[$kind];
        $snapshot = ['recipient' => $recipient, 'brand' => $brand, 'kind' => $kind,
            'subject' => $heading.' · '.$this->oneLine($order->number).' · '.$brand, 'heading' => $heading, 'message' => $message,
            'order_number' => $order->number, 'currency' => $order->currency, 'subtotal_cents' => $order->subtotal_cents,
            'discount_cents' => (int) $order->discount_cents,
            'shipping_cents' => $order->shipping_cents, 'tax_cents' => $order->tax_cents, 'total_cents' => $order->total_cents,
            'refunded_cents' => $order->refunded_cents,
            ...($kind === 'refund_confirmed' ? ['refund_cents' => $refundCents] : []),
            'items' => $order->lines->map(fn ($line) => ['title' => $liftReceipt && $line->carolinaLiftFinish() ? $line->invoiceTitle() : $line->title,
                'quantity' => $line->quantity, 'line_total_cents' => $line->line_total_cents])->all(),
            'carrier' => $shipment?->carrier, 'tracking_number' => $shipment?->tracking_number,
            ...($kind === 'exception' ? ['exception_episode' => data_get($shipment?->parcel, '_native.exception_episode')] : []),
            'order_url' => $readiness['public_url'] && $validToken ? $this->orderUrl($order, $readiness['public_url']) : null,
            ...$this->identity(), 'identity_fingerprint' => $this->identityFingerprint()];
        $ready = $readiness['ready'] && $validRecipient && $validToken;
        $notification = WebsiteOrderNotification::query()->firstOrCreate(['tenant_id' => $order->tenant_id, 'transition_key' => $key], [
            'website_order_id' => $order->id, 'website_shipment_id' => $shipment?->id, 'kind' => $kind,
            'snapshot' => $snapshot, 'status' => $ready ? 'pending' : 'blocked', 'next_attempt_at' => $ready ? now() : null,
            'failure_code' => $ready ? null : (! $validRecipient ? 'invalid_recipient' : (! $validToken ? 'invalid_order_access' : 'not_ready_at_transition')),
        ]);
        if ($notification->wasRecentlyCreated && $ready) {
            // A queue handoff failure must not undo, or misreport, an accepted payment.
            DB::afterCommit(fn () => $this->enqueue($notification->id));
        }
    }

    /** Safe setup-health data; no live provider calls, credentials, or shopper data. */
    public function readiness(Tenant $tenant): array
    {
        $blockers = [];
        if (! config('managed_website.order_notifications_enabled') || (! in_array($tenant->id, (array) config('managed_website.order_notifications_tenant_ids', []), true)
            && ! app(SelfServiceWebsiteCollectionAccess::class)->allows($tenant))) {
            $blockers[] = 'Native order notifications are not enabled for this workspace.';
        }
        if (! app(TenantModuleAccessResolver::class)->canAccess($tenant->id, 'managed_website')) {
            $blockers[] = 'The Managed Website entitlement is unavailable.';
        }
        $identity = $this->identity();
        $config = (array) config('mail.mailers.'.$identity['mailer'], []);
        $transport = (string) ($config['transport'] ?? '');
        // Laravel replaces every recipient with the configured global address after building a mailable.
        // Never send a private order link or a direct answer through that override.
        $override = data_get($config, 'to', config('mail.to'));
        if (isset($override['address']) || config('mail.driver')) {
            $blockers[] = 'Use a dedicated mailer without a recipient or legacy mail driver override.';
        }
        $allowed = ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun', 'ses_platform_confirmed'];
        if (app()->environment('testing')) {
            $allowed[] = 'array';
        }
        if (! config('managed_website.order_notifications_sender_approved') || $identity['mailer'] === ''
            || ! in_array($transport, $allowed, true) || ! filter_var($identity['from_address'], FILTER_VALIDATE_EMAIL)
            || preg_match('/[\r\n]/', $identity['from_address'].$identity['from_name']) || $identity['from_name'] === '') {
            $blockers[] = 'Select and approve a native transactional mailer and verified sender identity.';
        }
        if ($transport === 'ses_platform_confirmed') {
            try {
                app(\App\Services\Mail\PlatformSesOutbox::class)->assertConfiguration();
                if (strtolower($identity['from_address']) !== strtolower((string) config('ses_migration.platform_from'))) {
                    throw new \RuntimeException('The frozen native sender does not match the reviewed platform sender.');
                }
            } catch (\Throwable) {
                $blockers[] = 'The approved platform SES sender, rollout and budget are not ready.';
            }
        }
        $queueConnection = trim((string) config('managed_website.order_notifications_connection'));
        if (trim((string) config('managed_website.order_notifications_queue')) === '' || $queueConnection === '') {
            $blockers[] = 'Select a dedicated native order notification queue.';
        }
        if (! app()->environment('testing')) {
            $connection = (array) config('queue.connections.'.$queueConnection, []);
            if (! in_array($connection['driver'] ?? null, ['database', 'redis', 'sqs', 'beanstalkd'], true)) {
                $blockers[] = 'Native order updates require a persistent queue worker.';
            } elseif (in_array($connection['driver'], ['database', 'redis', 'beanstalkd'], true)
                && (! is_int($connection['retry_after'] ?? null) || $connection['retry_after'] <= SendWebsiteOrderNotification::TIMEOUT)) {
                $blockers[] = 'Configure a queue lease longer than the native notification job timeout.';
            }
            // SQS retains its existing durable-driver admission. Its external
            // visibility timeout needs operator review, not a fabricated local proof.
        }
        $site = TenantSite::query()->forTenantId($tenant->id)->first();
        $url = $site ? $this->publicUrl($site) : null;
        if (! $url || ! app(ManagedWebsiteService::class)->publicPage($tenant, '')) {
            $blockers[] = 'A published native Website and verified public host are required for private order links.';
        }

        return ['ready' => $blockers === [], 'blockers' => $blockers, 'public_url' => $url, 'mailer' => $identity['mailer'], 'transport' => $transport];
    }

    public function deliver(int $id): void
    {
        $notification = DB::transaction(function () use ($id): ?WebsiteOrderNotification {
            $row = WebsiteOrderNotification::query()->lockForUpdate()->find($id);
            if (! $row || ! in_array($row->status, ['pending', 'queued', 'retry'], true)
                || ($row->status !== 'queued' && $row->next_attempt_at?->isFuture())) {
                return null;
            }
            // A delayed signed event can contradict the prior review after
            // the retry is queued. Recheck with the same lock used by the
            // event receiver before opening another SMTP attempt.
            if (filled(data_get($row->snapshot, 'sendgrid_evidence.type'))) {
                $row->update(['status' => 'unknown', 'failure_code' => 'sendgrid_delivery_reported', 'next_attempt_at' => null]);

                return null;
            }
            $promisesFulfillment = in_array($row->kind, ['confirmed', 'preparing'], true);
            $order = WebsiteOrder::query()->withoutPosSimulation()->forTenantId($row->tenant_id)
                ->when($promisesFulfillment || isset(self::HANDOFF[$row->kind]), fn ($query) => $query->sharedLock())
                ->find($row->website_order_id);
            $tenant = Tenant::query()->find($row->tenant_id);
            $readiness = $tenant ? $this->readiness($tenant) : ['ready' => false, 'public_url' => null];
            $expectedUrl = $order && $readiness['public_url'] ? $this->orderUrl($order, $readiness['public_url']) : null;
            if (! $order || ! in_array($order->source, ['native', 'staff_quote', 'staff_draft_invoice'], true) || ! $readiness['ready'] || $expectedUrl !== data_get($row->snapshot, 'order_url')
                || ! hash_equals((string) data_get($row->snapshot, 'identity_fingerprint', ''), $this->identityFingerprint())) {
                $row->update(['status' => 'blocked', 'failure_code' => 'readiness_changed', 'next_attempt_at' => null]);

                return null;
            }
            // Only promises of future fulfillment depend on payment eligibility.
            // An actual carrier handoff or delivery remains useful after a refund.
            if (($promisesFulfillment && $order->nativeRefundPending())
                || ($row->website_shipment_id === null && $row->kind === $order->localPreparationStatus() && $order->localPreparationRefundPending())) {
                // No send was attempted. Recheck after reconciliation without spending a delivery attempt.
                $row->update(['status' => 'retry', 'failure_code' => 'refund_pending', 'next_attempt_at' => now()->addMinutes(5)]);

                return null;
            }
            if (($promisesFulfillment && $order->source === 'native' && ! app(WebsitePaymentService::class)->canFulfill($order))
                || ! $this->current($row, $order)) {
                $row->update(['status' => 'superseded', 'failure_code' => 'transition_superseded', 'next_attempt_at' => null]);

                return null;
            }
            if ($row->attempts >= 5) {
                $row->update(['status' => 'failed', 'failure_code' => 'attempt_limit', 'next_attempt_at' => null]);

                return null;
            }
            $token = (string) Str::uuid();
            $snapshot = app(WebsiteOrderDeliveryEvidence::class)->snapshotForAttempt($row, $token);
            $row->update(['status' => 'processing', 'attempts' => $row->attempts + 1,
                'lease_token' => $token, 'lease_expires_at' => now()->addMinutes(5), 'next_attempt_at' => null]
                + ($snapshot === null ? [] : ['snapshot' => $snapshot]));

            return $row;
        });
        if (! $notification) {
            return;
        }
        $transport = app(WebsiteOrderNotificationTransport::class);
        try {
            $mail = $transport->prepare($notification);
        } catch (\Throwable $exception) {
            $this->finish($notification, ['status' => $notification->attempts >= 5 ? 'failed' : 'retry', 'failure_code' => 'local_preparation_failed',
                'next_attempt_at' => $notification->attempts >= 5 ? null : now()->addMinutes(min(60, 2 ** $notification->attempts))]);

            return;
        }
        try {
            $messageId = $transport->send($notification, $mail);
        } catch (\Throwable $exception) {
            // A send exception can follow provider acceptance. Never guess and resend.
            $this->finish($notification, ['status' => 'unknown', 'failure_code' => 'transport_acceptance_unknown']);

            return;
        }
        // If this save fails or the worker dies, the lease expires into unknown,
        // not pending. A provider-accepted message must never be sent blindly again.
        $this->finish($notification, ['status' => 'accepted', 'accepted_at' => now(), 'provider_message_id' => mb_substr($messageId, 0, 255), 'failure_code' => null]);
    }

    /** Explicit operator action only. This never makes blocked history auto-send. */
    public function retryBlocked(WebsiteOrder $order, int $id, User $actor, string $reason): void
    {
        $order->assertNotPosSimulation();
        app(WebsiteShippingAccessService::class)->authorize($actor, $order->tenant_id);
        abort_if(mb_strlen(trim($reason)) < 10 || mb_strlen($reason) > 1000, 422, 'Record the reason for retrying this update.');
        DB::transaction(function () use ($order, $id, $actor, $reason): void {
            $row = WebsiteOrderNotification::query()->forTenantId($order->tenant_id)->where('website_order_id', $order->id)->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($row->status, ['blocked', 'failed'], true), 422, 'Only a blocked or locally failed update can be retried here.');
            abort_if(filled(data_get($row->snapshot, 'sendgrid_evidence.type')), 422, 'SendGrid has a delivery result for this attempt. Review it before contacting the customer.');
            $order = WebsiteOrder::query()->withoutPosSimulation()->forTenantId($order->tenant_id)->findOrFail($order->id);
            $readiness = $this->readiness(Tenant::query()->findOrFail($order->tenant_id));
            abort_unless($readiness['ready'] && $this->current($row, $order), 422, 'Restore notification readiness and review the current order state first.');
            $snapshot = $row->snapshot;
            abort_unless(filter_var($snapshot['recipient'] ?? '', FILTER_VALIDATE_EMAIL) && preg_match('/^[A-Za-z0-9]{56}$/', (string) $order->lookup_token), 422, 'This saved recipient or private order link needs review.');
            if ($row->failure_code === 'operator_confirmed_not_accepted' && filled(data_get($snapshot, 'sendgrid_attempt.token'))) {
                $snapshot['sendgrid_reviewed_retry'] = true;
            }
            $row->update(['snapshot' => array_merge($snapshot, $this->identity(), ['identity_fingerprint' => $this->identityFingerprint(), 'order_url' => $this->orderUrl($order, $readiness['public_url'])]),
                'status' => 'pending', 'attempts' => 0, 'failure_code' => null, 'next_attempt_at' => now()]);
            $this->audit($order, $row, $actor, 'notification_retry_requested', $reason);
            DB::afterCommit(fn () => $this->enqueue($row->id));
        });
    }

    /** Provider evidence must resolve ambiguity before a deliberate retry is possible. */
    public function resolveUnknown(WebsiteOrder $order, int $id, User $actor, string $outcome, string $reason): void
    {
        $order->assertNotPosSimulation();
        app(WebsiteShippingAccessService::class)->authorize($actor, $order->tenant_id);
        abort_unless(in_array($outcome, ['accepted', 'confirmed_not_accepted'], true) && mb_strlen(trim($reason)) >= 10 && mb_strlen($reason) <= 1000, 422, 'Record the provider evidence and its acceptance outcome.');
        DB::transaction(function () use ($order, $id, $actor, $outcome, $reason): void {
            $row = WebsiteOrderNotification::query()->forTenantId($order->tenant_id)->where('website_order_id', $order->id)->lockForUpdate()->findOrFail($id);
            abort_unless($row->status === 'unknown', 422, 'This update has no unresolved transport acceptance.');
            abort_if($outcome === 'confirmed_not_accepted' && filled(data_get($row->snapshot, 'sendgrid_evidence.type')),
                422, 'SendGrid already has a delivery result for this attempt.');
            $row->update($outcome === 'accepted'
                ? ['status' => 'accepted', 'accepted_at' => now(), 'failure_code' => 'operator_confirmed_acceptance']
                : ['status' => 'blocked', 'failure_code' => 'operator_confirmed_not_accepted']);
            $this->audit($order, $row, $actor, 'notification_acceptance_reviewed', $outcome.': '.trim($reason));
            // A separate explicit retryBlocked action is required after evidence
            // confirms nonacceptance. This review never dispatches any email.
        });
    }

    /** Recover a missed queue dispatch; expired processing leases are ambiguous. */
    public function scan(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $unknown = 0;
        foreach (WebsiteOrderNotification::query()->where('status', 'processing')->where('lease_expires_at', '<=', now())->orderBy('id')->limit($limit)->pluck('id') as $id) {
            $unknown += WebsiteOrderNotification::query()->whereKey($id)->where('status', 'processing')->where('lease_expires_at', '<=', now())
                ->update(['status' => 'unknown', 'failure_code' => 'send_lease_expired', 'lease_token' => null, 'lease_expires_at' => null]);
        }
        $enqueued = $deferred = 0;
        $rows = WebsiteOrderNotification::query()->whereIn('status', ['pending', 'queued', 'retry'])->where('next_attempt_at', '<=', now())
            ->orderBy('next_attempt_at')->orderBy('id')->limit($limit)->pluck('id');
        foreach ($rows as $id) {
            $this->enqueue($id) ? $enqueued++ : $deferred++;
        }

        return compact('enqueued', 'deferred', 'unknown');
    }

    private function enqueue(int $id): bool
    {
        $claimed = DB::transaction(function () use ($id): bool {
            $row = WebsiteOrderNotification::query()->lockForUpdate()->find($id);
            if (! $row || ! in_array($row->status, ['pending', 'queued', 'retry'], true) || $row->next_attempt_at?->isFuture()) {
                return false;
            }
            $row->update(['status' => 'queued', 'next_attempt_at' => now()->addMinutes(5)]);

            return true;
        });
        if (! $claimed) {
            return true;
        }
        try {
            SendWebsiteOrderNotification::dispatch($id);

            return true;
        } catch (\Throwable $exception) {
            Log::warning('Native Website notification queue handoff deferred.', ['website_order_notification_id' => $id, 'exception_type' => $exception::class]);

            return false;
        }
    }

    private function finish(WebsiteOrderNotification $notification, array $state): void
    {
        WebsiteOrderNotification::query()->forTenantId($notification->tenant_id)->whereKey($notification->id)
            ->where('status', 'processing')->where('lease_token', $notification->lease_token)
            ->update($state + ['lease_token' => null, 'lease_expires_at' => null, 'updated_at' => now()]);
    }

    private function identity(): array
    {
        return ['mailer' => trim((string) config('managed_website.order_notifications_mailer')),
            'from_address' => trim((string) config('managed_website.order_notifications_from_address')),
            'from_name' => trim((string) config('managed_website.order_notifications_from_name'))];
    }

    private function identityFingerprint(): string
    {
        return hash('sha256', json_encode($this->identity(), JSON_THROW_ON_ERROR));
    }

    private function oneLine(string $value): string
    {
        return mb_substr(trim(preg_replace('/[\r\n]+/', ' ', strip_tags($value))), 0, 190);
    }

    private function orderUrl(WebsiteOrder $order, string $base): string
    {
        if (in_array($order->source, ['staff_quote', 'staff_draft_invoice'], true)) {
            return app(ManagedWebsiteDomainService::class)->invoiceUrl($order, $base);
        }

        return rtrim($base, '/').'/orders/track?'.http_build_query(['order' => $order->number, 'token' => $order->lookup_token], '', '&', PHP_QUERY_RFC3986);
    }

    private function current(WebsiteOrderNotification $row, WebsiteOrder $order): bool
    {
        if (! in_array($order->source, ['native', 'staff_quote', 'staff_draft_invoice'], true)) {
            return false;
        }
        if (isset(self::HANDOFF[$row->kind])) {
            return $row->website_shipment_id === null && $row->kind === $order->localUpdateKind();
        }
        if ($row->kind === 'payment_review') {
            return in_array($order->payment_status, ['payment_review', 'paid_review'], true);
        }
        if (in_array($row->kind, ['confirmed', 'invoice_payment'], true)) {
            // An earlier refund must not hide a later accepted installment receipt.
            return $order->refunded_cents <= (int) data_get($row->snapshot, 'refunded_cents', 0);
        }
        if ($row->kind === 'refund_confirmed') {
            return in_array($order->payment_status, ['partially_refunded', 'refunded'], true)
                && data_get($row->snapshot, 'refund_cents', 0) > 0
                && data_get($row->snapshot, 'refunded_cents', 0) <= $order->refunded_cents;
        }
        $shipment = WebsiteShipment::query()->forTenantId($order->tenant_id)->where('website_order_id', $order->id)->find($row->website_shipment_id);
        if (! $shipment || data_get($shipment->parcel, '_native.retired')) {
            return false;
        }

        return match ($row->kind) {
            'preparing' => ! $shipment->carrierHold() && ! data_get($shipment->parcel, '_native.handed_over_at') && ! data_get($shipment->parcel, '_native.carrier_accepted_at') && in_array($shipment->status, ['label_purchased', 'packed'], true),
            'shipped' => ! $shipment->carrierHold() && $shipment->status !== 'delivered'
                && (data_get($shipment->parcel, '_native.handed_over_at') || data_get($shipment->parcel, '_native.carrier_accepted_at')
                    || in_array($shipment->status, ['handed_over', 'shipped', 'in_transit', 'out_for_delivery', 'available_for_pickup'], true)),
            'label_updated' => ! $shipment->carrierHold() && $shipment->status !== 'delivered',
            'delivered' => $shipment->status === 'delivered',
            'exception' => data_get($row->snapshot, 'exception_episode') === data_get($shipment->parcel, '_native.exception_episode')
                && (data_get($shipment->parcel, '_native.exception_active') || in_array($shipment->status, ['failure', 'return_to_sender', 'error'], true)),
            default => false,
        };
    }

    private function audit(WebsiteOrder $order, WebsiteOrderNotification $row, User $actor, string $type, string $reason): void
    {
        WebsiteOrderEvent::query()->create(['tenant_id' => $order->tenant_id, 'website_order_id' => $order->id, 'user_id' => $actor->id,
            'event_type' => $type, 'visibility' => 'staff', 'message' => 'Order update reviewed by staff.',
            'data' => ['website_order_notification_id' => $row->id, 'reason' => trim($reason)]]);
    }

    private function publicUrl(TenantSite $site): ?string
    {
        // Private order routes stay on the owned application-backed store host.
        // Custom-domain relays intentionally expose public website pages only.
        $host = $site->subdomain.'.'.trim((string) config('tenancy.domains.canonical.base_domain'));
        if (! filter_var('https://'.$host, FILTER_VALIDATE_URL) || ! preg_match('/^[a-z0-9]+(?:[a-z0-9.-]*[a-z0-9])?$/', $host)
            || ! app(ManagedWebsiteService::class)->publicHostAllowed($site, $host)) {
            return null;
        }

        return 'https://'.$host;
    }
}
