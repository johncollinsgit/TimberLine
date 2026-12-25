<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\BoothInvoice;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use App\Models\User;
use App\Services\Pos\PosException;
use App\Services\Pos\PosStore;
use App\Services\Pos\SquareClient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BoothInvoices
{
    public function enabled(): bool
    {
        return config('marketplace.enabled') && config('marketplace.booth_invoices') && config('pos_live.enabled')
            && ! config('enterprise.runtime') && (config('pos_live.square_environment') === 'sandbox'
                ? app()->environment(['local', 'testing'])
                : (config('pos_live.square_environment') === 'production' && config('marketplace.booth_live_verified')
                    && filled(config('marketplace.booth_signature_key'))));
    }

    public function binding(int $market): ?Operation
    {
        return Operation::where(['kind' => 'booth_binding', 'subject_id' => $market, 'status' => 'active'])->first();
    }

    // The original organizer must still administer the same verified workspace. Receiving
    // an already-issued payment may be reconciled even after a membership is revoked.
    public function authorizedBinding(int $marketId, array $terms): bool
    {
        $binding = $this->binding($marketId);
        if (! $binding?->actor_user_id) {
            return false;
        }
        $payload = $binding->payload;
        foreach (['identity_id', 'tenant_id', 'connection_id', 'merchant', 'location', 'runtime'] as $key) {
            if (! isset($terms[$key]) || $terms[$key] !== ($payload[$key] ?? null)) {
                return false;
            }
        }
        $identity = Identity::where('active', true)->find($payload['identity_id']);
        $user = User::where('is_active', true)->whereNotNull('email_verified_at')->find($binding->actor_user_id);

        return $identity && $user && strcasecmp(trim($identity->email), trim($user->email)) === 0
            && MarketOrganizer::where('market_id', $marketId)->where('identity_id', $identity->id)->where('status', 'approved')->exists()
            && $user->tenants()->whereKey($payload['tenant_id'])->wherePivot('membership_active', true)
                ->wherePivotIn('role', ['owner', 'tenant_owner', 'admin'])->exists();
    }

    public function assertChangeAllowed(VendorAccount $vendor): void
    {
        if (BoothFeeSandbox::enabled() && Operation::where(['kind' => 'booth_sandbox_payment', 'subject_id' => $vendor->id])
            ->whereIn('status', ['pending', 'review'])->exists()) {
            throw ValidationException::withMessages(['invoice' => 'Reconcile the sandbox payment before changing this reservation.']);
        }
        if (BoothInvoice::where('open_vendor', $vendor->id)->exists()) {
            throw ValidationException::withMessages(['invoice' => 'An invoice is outstanding. Verify or cancel it before changing this reservation.']);
        }
    }

    public function paymentUrl(VendorAccount $vendor): ?string
    {
        if (! $this->enabled() || $vendor->needsBoothAgreement() || ! $vendor->balanceCents() || ! in_array($vendor->status, ['invited', 'confirmed'], true)
            || $vendor->hold_until?->isPast() || ! $vendor->accepted_at && $vendor->status === 'invited') {
            return null;
        }
        $record = BoothInvoice::where('open_vendor', $vendor->id)->where('state', 'open')->first();
        if (! $record || (int) $record->market_id !== $vendor->market_id || (int) $record->vendor_id !== $vendor->id
            || ! hash_equals($record->details['email'], (string) $vendor->billingEmail())
            || ! $this->authorizedBinding($vendor->market_id, $record->details)
            || ($vendor->details['event'] ?? null) !== app(MarketApplications::class)->eventVersion($vendor->market)) {
            return null;
        }
        $url = $record->details['url'] ?? '';
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || str_contains($url, '\\')
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null || parse_url($url, PHP_URL_PORT) !== null) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return parse_url($url, PHP_URL_SCHEME) === 'https' && preg_match('/^(?:[a-z0-9-]+\.)*(?:squareup\.com|squareupsandbox\.com|square\.site|square\.link|square\.com|squareup\.link)$/D', $host) ? $url : null;
    }

    public function issue(int $marketId, int $vendorId, Identity $actor, int $revision, int $deposit = 0): BoothInvoice
    {
        abort_unless($this->enabled(), 403);
        $row = DB::transaction(function () use ($marketId, $vendorId, $actor, $revision, $deposit) {
            $market = app(MarketApplications::class)->managed($marketId, $actor, true);
            $vendor = VendorAccount::where('market_id', $market->id)->lockForUpdate()->findOrFail($vendorId);
            abort_if($vendor->needsBoothAgreement(), 409, 'The vendor must accept the booth terms first.');
            $binding = $this->binding($marketId);
            abort_unless($binding && (int) $binding->payload['identity_id'] === $actor->id && $this->authorizedBinding($marketId, $binding->payload), 403);
            abort_unless($market->status === 'published' && ($vendor->details['event'] ?? null) === app(MarketApplications::class)->eventVersion($market),
                409, 'Review the event and the accepted booth details before invoicing.');
            $this->assertChangeAllowed($vendor);
            $amount = $vendor->balanceCents();
            abort_unless($revision === $vendor->revision && $amount > 0 && ! $vendor->hold_until?->isPast()
                && ($vendor->status === 'confirmed' || ($vendor->status === 'invited' && $vendor->accepted_at)), 409);
            $email = $vendor->billingEmail();
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['invoice' => 'Verify a billing email for this vendor first.']);
            }
            $today = now($market->timezone)->toDateString();
            $due = $vendor->due_on?->toDateString() ?? $vendor->hold_until?->timezone($market->timezone)->toDateString() ?? $today;
            if ($vendor->hold_until && $due > $vendor->hold_until->timezone($market->timezone)->toDateString()) {
                throw ValidationException::withMessages(['invoice' => 'Set the balance due no later than the hold deadline or extend the reservation.']);
            }
            if ($deposit && (! config('marketplace.booth_deposits') || $deposit < 1 || $deposit >= $amount || $due <= $today)) {
                throw ValidationException::withMessages(['deposit' => 'Set a smaller deposit and a future balance deadline.']);
            }
            $record = new BoothInvoice([
                'intent' => (string) Str::uuid(), 'open_vendor' => $vendorId, 'vendor_id' => $vendorId, 'market_id' => $marketId,
                'amount_cents' => $amount, 'state' => 'issuing', 'tenant_id' => $binding->payload['tenant_id'],
                'details' => [...$binding->payload, 'email' => $email, 'vendor' => $vendor->name,
                    'title' => Str::limit($market->name.' · Booth '.($vendor->booth ?: 'space'), 120, ''),
                    'due' => max($today, $due), 'today' => $today, 'deposit' => $deposit],
            ]);
            // Check the local runtime and connection before reserving the vendor. No provider call inside the lock.
            try {
                $this->connection($record);
            } catch (PosException) {
                throw ValidationException::withMessages(['invoice' => 'Verify the original Square connection before issuing an invoice.']);
            }
            $record->save();

            return $record;
        });

        return $this->publish($row);
    }

    private function connection(BoothInvoice $row): object
    {
        abort_unless($this->enabled(), 403);
        $d = $row->details;
        abort_unless($d['runtime'] === app(PosStore::class)->runtime(), 409);
        $connection = app(SquareClient::class)->connection($row->tenant_id, $d['connection_id']);
        abort_unless($connection->environment === config('pos_live.square_environment') && $connection->merchant_id === $d['merchant']
            && $connection->provider_location_id === $d['location'] && $connection->active && $connection->verified_at, 409);

        return $connection;
    }

    private function publish(BoothInvoice $row, bool $retry = false): BoothInvoice
    {
        $client = app(SquareClient::class);
        $d = $row->details;
        $mayHaveWritten = $retry;
        try {
            $connection = $this->connection($row);
            $client->verify($connection, false);
            $mayHaveWritten = true;
            $post = fn ($path, $body, $step) => $client->post($connection, $path, ['idempotency_key' => $row->intent.'-'.$step] + $body);
            if (! isset($d['customer'])) {
                $d['customer'] = $post('/v2/customers', ['email_address' => $d['email'], 'company_name' => Str::limit($d['vendor'], 100, ''), 'reference_id' => 'mm-vendor-'.$row->vendor_id], 'c')['customer']['id'] ?? null;
                throw_unless(filled($d['customer']), \RuntimeException::class);
                $row->update(['details' => $d]);
            }
            if (! isset($d['order'])) {
                $order = $post('/v2/orders', ['order' => ['location_id' => $d['location'], 'reference_id' => $row->intent,
                    'line_items' => [['name' => $d['title'], 'quantity' => '1', 'base_price_money' => ['amount' => $row->amount_cents, 'currency' => 'USD']]]]], 'o')['order'] ?? [];
                throw_unless(filled($order['id'] ?? null) && ($order['location_id'] ?? null) === $d['location'], \RuntimeException::class);
                $d['order'] = $order['id'];
                $row->update(['details' => $d]);
            }
            if (! $row->provider_invoice) {
                $requests = [];
                if ($d['deposit']) {
                    $requests[] = ['request_type' => 'DEPOSIT', 'due_date' => $d['today'], 'fixed_amount_requested_money' => ['amount' => $d['deposit'], 'currency' => 'USD'], 'automatic_payment_source' => 'NONE'];
                }
                $requests[] = ['request_type' => 'BALANCE', 'due_date' => $d['due'], 'automatic_payment_source' => 'NONE'];
                $invoice = $post('/v2/invoices', ['invoice' => [
                    'order_id' => $d['order'], 'location_id' => $d['location'], 'primary_recipient' => ['customer_id' => $d['customer']],
                    'delivery_method' => 'SHARE_MANUALLY', 'accepted_payment_methods' => ['card' => true],
                    'payment_requests' => $requests, 'title' => $d['title'],
                ]], 'i')['invoice'] ?? [];
                throw_unless(filled($invoice['id'] ?? null) && isset($invoice['version']), \RuntimeException::class);
                $d['version'] = $invoice['version'];
                $row->update(['provider_invoice' => $invoice['id'], 'details' => $d]);
            }
            $post('/v2/invoices/'.rawurlencode($row->provider_invoice).'/publish', ['version' => $d['version']], 'p');

            return $this->sync($row);
        } catch (\Throwable $e) {
            if (! $mayHaveWritten) {
                BoothInvoice::whereKey($row->id)->where('state', 'issuing')->update(['state' => 'failed', 'open_vendor' => null]);
                throw ValidationException::withMessages(['invoice' => 'Square could not verify this location. No invoice was created. Check the connection before trying again.']);
            }
            BoothInvoice::whereKey($row->id)->where('state', 'issuing')->update(['state' => 'review']);
            throw ValidationException::withMessages(['invoice' => 'Square did not confirm issuance. This place remains reserved. Reconcile the original request before trying another invoice.']);
        }
    }

    public function retry(BoothInvoice $row): BoothInvoice
    {
        $record = DB::transaction(function () use ($row) {
            $market = Market::whereNull('superseded_by_market_id')->where('status', 'published')->where('ends_at', '>', now())
                ->lockForUpdate()->findOrFail($row->market_id);
            $vendor = VendorAccount::where('market_id', $market->id)->lockForUpdate()->findOrFail($row->vendor_id);
            $locked = BoothInvoice::where('market_id', $market->id)->where('vendor_id', $vendor->id)->lockForUpdate()->findOrFail($row->id);
            abort_unless($this->authorizedBinding($market->id, $locked->details), 403);
            abort_unless($locked->state === 'review' && $locked->open_vendor && $locked->created_at->gt(now()->subHour())
                && $vendor->active() && ! $vendor->hold_until?->isPast() && ! $locked->received_cents
                && ($vendor->details['event'] ?? null) === app(MarketApplications::class)->eventVersion($market)
                && $vendor->balanceCents() === $locked->amount_cents && $locked->details['email'] === $vendor->billingEmail(), 409);
            $locked->update(['state' => 'issuing']);

            return $locked;
        });

        return $this->publish($record, true);
    }

    public function sync(BoothInvoice $row, bool $cancel = false): BoothInvoice
    {
        if ($cancel) {
            abort_unless($this->authorizedBinding($row->market_id, $row->details), 403);
            abort_unless($row->state === 'open' && ! $row->received_cents && $row->open_vendor, 409);
        }
        $client = app(SquareClient::class);
        $connection = $this->connection($row);
        $d = $row->details;
        abort_unless($row->provider_invoice, 409);
        $path = '/v2/invoices/'.rawurlencode($row->provider_invoice);
        $invoice = $client->get($connection, $path)['invoice'] ?? [];
        $this->verifyInvoice($row, $invoice);
        if ($cancel && in_array($invoice['status'], ['UNPAID', 'SCHEDULED'], true)) {
            $client->post($connection, $path.'/cancel', ['version' => $invoice['version']]);
            $invoice = $client->get($connection, $path)['invoice'] ?? [];
            $this->verifyInvoice($row, $invoice);
        }
        $order = $client->get($connection, '/v2/orders/'.rawurlencode($d['order']))['order'] ?? [];
        abort_unless(($order['id'] ?? null) === $d['order'] && ($order['location_id'] ?? null) === $d['location']
            && ($order['reference_id'] ?? null) === $row->intent && ($order['total_money']['currency'] ?? null) === 'USD'
            && ($order['total_money']['amount'] ?? null) === $row->amount_cents, 409);
        $payments = [];
        foreach ($order['tenders'] ?? [] as $tender) {
            $id = $tender['payment_id'] ?? $tender['id'] ?? null;
            abort_unless(is_string($id) && $id !== '', 409);
            $p = $client->get($connection, '/v2/payments/'.rawurlencode($id))['payment'] ?? [];
            abort_unless(($p['id'] ?? null) === $id && ($p['location_id'] ?? null) === $d['location'] && ($p['order_id'] ?? null) === $d['order'], 409);
            if (in_array($p['status'] ?? null, ['FAILED', 'CANCELED'], true)) {
                continue;
            }
            abort_unless(($p['status'] ?? null) === 'COMPLETED' && ($p['amount_money']['currency'] ?? null) === 'USD'
                && is_int($p['amount_money']['amount'] ?? null) && $p['amount_money']['amount'] > 0
                && (! isset($p['refunded_money']) || (($p['refunded_money']['currency'] ?? null) === 'USD'
                    && is_int($p['refunded_money']['amount'] ?? null) && $p['refunded_money']['amount'] >= 0)), 409);
            $payments[$id] = ['amount' => (int) $p['amount_money']['amount'], 'refunded' => (int) ($p['refunded_money']['amount'] ?? 0)];
            abort_if($payments[$id]['refunded'] > $payments[$id]['amount'], 409);
        }
        $paid = array_sum(array_column($payments, 'amount'));
        $refunded = array_sum(array_column($payments, 'refunded'));
        abort_unless($paid <= $row->amount_cents && match ($invoice['status']) {
            'PAID' => $paid === $row->amount_cents && ! $refunded,
            'PARTIALLY_PAID' => $paid > 0 && $paid < $row->amount_cents && ! $refunded,
            'PARTIALLY_REFUNDED' => $refunded > 0 && $refunded < $paid,
            'REFUNDED' => $refunded > 0 && $refunded === $paid,
            'UNPAID','SCHEDULED','CANCELED' => ! $paid,
            default => false,
        }, 409);

        return DB::transaction(function () use ($row, $paid, $refunded, $invoice, $payments) {
            Market::lockForUpdate()->findOrFail($row->market_id);
            $vendor = VendorAccount::where('market_id', $row->market_id)->lockForUpdate()->findOrFail($row->vendor_id);
            $locked = BoothInvoice::lockForUpdate()->findOrFail($row->id);
            $details = $locked->details;
            if ($invoice['version'] < ($details['version'] ?? 0) || $paid < $locked->received_cents || $refunded < $locked->refunded_cents) {
                return $locked;
            }
            if (! $locked->open_vendor && ! $locked->received_cents) {
                // A stale unpaid result can never reopen a closed link.
                abort_if($paid > 0, 409);

                return $locked;
            }
            foreach ($details['payments'] ?? [] as $id => $confirmed) {
                abort_unless(isset($payments[$id]) && $payments[$id]['amount'] === $confirmed['amount']
                    && $payments[$id]['refunded'] >= $confirmed['refunded'], 409);
            }
            $desk = app(VendorDesk::class);
            if ($paid > $locked->received_cents) {
                $desk->recordSquarePayment($vendor, $row->intent.'-paid-'.$paid, $paid - $locked->received_cents);
            }
            if ($refunded > $locked->refunded_cents) {
                $desk->recordSquarePayment($vendor->fresh(), $row->intent.'-refund-'.$refunded, $refunded - $locked->refunded_cents, true);
            }
            $state = match ($invoice['status']) {
                'PAID' => 'paid','REFUNDED' => 'refunded','PARTIALLY_REFUNDED' => 'part_refund','CANCELED' => 'canceled',default => 'open',
            };
            $locked->update(['state' => $state, 'open_vendor' => $state === 'open' ? $vendor->id : null,
                'received_cents' => $paid, 'refunded_cents' => $refunded, 'checked_at' => now(),
                'details' => [...$details, 'version' => $invoice['version'], 'payments' => $payments, 'url' => $state === 'open' ? ($invoice['public_url'] ?? null) : null]]);

            return $locked;
        });
    }

    private function verifyInvoice(BoothInvoice $row, array $invoice): void
    {
        abort_unless(($invoice['id'] ?? null) === $row->provider_invoice && ($invoice['order_id'] ?? null) === $row->details['order']
            && ($invoice['location_id'] ?? null) === $row->details['location'] && ($invoice['primary_recipient']['customer_id'] ?? null) === $row->details['customer']
            && is_string($invoice['status'] ?? null) && is_int($invoice['version'] ?? null) && $invoice['version'] >= 0, 409);
    }
}
