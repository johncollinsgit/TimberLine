<?php

namespace App\Services\Marketplace;

use App\Jobs\DeliverVendorNotice;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\VendorAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class VendorNotices
{
    public const MAIL = 'mm_vendor_notice';

    public const TIMES = ['before' => '24 hours before', 'due' => 'When due', 'after' => '24 hours overdue'];

    public function __construct(private MarketplaceNotifications $notifications) {}

    public function emailEnabled(): bool
    {
        return config('marketplace_alerts.email_enabled') && filled(config('services.sendgrid.api_key'));
    }

    public function requireEmail(): void
    {
        if (! $this->emailEnabled()) {
            throw ValidationException::withMessages(['channels' => 'Event email delivery is off. Use the inbox or share the private invitation directly.']);
        }
    }

    public function send(Market $market, VendorAccount $vendor, array $channels, array $items, int $ownerId, string $action, ?string $slot = null): void
    {
        abort_if($market->status !== 'published' || ! $vendor->active(), 409);
        if (app(MarketNotices::class)->cancelled($market)) {
            throw ValidationException::withMessages(['channels' => 'This date was canceled. Booth notices are paused.']);
        }
        if ($vendor->last_notice_at?->gt(now()->subHour())) {
            throw ValidationException::withMessages(['channels' => 'A notice went out within the last hour. Give this vendor time to respond.']);
        }
        $items = $action === 'remind' ? $items : [];
        $selected = array_intersect_key($vendor->outstanding(), array_flip($items));
        if ($action === 'remind' && (! $selected || count($selected) !== count($items))) {
            throw ValidationException::withMessages(['items' => 'Choose only items that are still outstanding.']);
        }
        if (in_array('email', $channels, true)) {
            $this->requireEmail();
            $email = $vendor->billingEmail();
            if (! $email) {
                throw ValidationException::withMessages(['channels' => 'No active vendor email is available.']);
            }
        }
        $audit = Audit::create(['action' => 'market.vendor_'.$action, 'identity_id' => $ownerId, 'subject_id' => $vendor->market_id,
            'details' => ['vendor_id' => $vendor->id, 'items' => $items, 'channels' => $channels, 'scheduled' => $slot !== null]]);
        if (in_array('inbox', $channels, true) && (! $vendor->maker_id || $vendor->maker?->status !== 'approved'
            || ! $this->notifications->vendorReminder($vendor->maker, $market, $vendor->id, $audit->id, array_values($selected), $this->deadline($vendor, $market)))) {
            throw ValidationException::withMessages(['channels' => 'This vendor has no active maker inbox.']);
        }
        $details = $vendor->details;
        if ($slot) {
            $details['sent'][$slot] = now()->toIso8601String();
        }
        if (isset($email)) {
            $notice = Operation::create(['uuid' => (string) Str::uuid(), 'kind' => self::MAIL, 'subject_id' => $vendor->id, 'status' => 'queued',
                'payload' => ['market_id' => $market->id, 'owner' => $ownerId, 'recipient' => $email,
                    'token' => $vendor->invite_token, 'items' => $items, 'action' => $action, 'slot' => $slot]]);
            $details['mail_id'] = $notice->id;
            DeliverVendorNotice::dispatch($notice->id)->afterCommit();
        }
        $details['last_channels'] = $channels;
        $vendor->update(['details' => $details, 'last_notice_at' => now(), 'revision' => $vendor->revision + 1]);
    }

    private function deadline(VendorAccount $vendor, Market $market): ?string
    {
        return $vendor->hold_until?->timezone($market->timezone)->format('M j, g:i a T') ?? $vendor->due_on?->format('M j, Y');
    }

    private function authorized(int $marketId, int $ownerId): bool
    {
        return MarketOrganizer::where('market_id', $marketId)->where('identity_id', $ownerId)->where('status', 'approved')
            ->whereHas('identity', fn ($q) => $q->where('active', true))->exists();
    }

    // A single claim prevents retries after a transport timeout from sending a second copy.
    public function deliver(int $id, MarketplaceAlertTransport $transport): void
    {
        $outbox = Operation::whereKey($id)->where('kind', self::MAIL);
        if (! (clone $outbox)->where('status', 'queued')->update(['status' => 'sending'])) {
            return;
        }
        $notice = $outbox->firstOrFail();
        $data = $notice->payload;
        $vendor = VendorAccount::with('market')->where('market_id', $data['market_id'])->find($notice->subject_id);
        $market = $vendor?->market;
        $scheduled = $data['slot'] !== null;
        if (! $this->emailEnabled() || ! config('marketplace.enabled') || ! $market || ! $vendor->active()
            || $market->status !== 'published' || $market->superseded_by_market_id || $market->ends_at->isPast()
            || $notice->created_at->lt(now()->subDay()) || ! $this->authorized($market->id, $data['owner'])
            || $vendor->billingEmail() !== $data['recipient'] || $vendor->invite_token !== $data['token']
            || ($vendor->details['mail_id'] ?? null) !== $id
            || ($scheduled && ! $this->scheduleActive($vendor, $data))
            || app(MarketNotices::class)->cancelled($market)) {
            $notice->update(['status' => 'cancelled']);

            return;
        }
        $items = array_intersect_key($vendor->outstanding(), array_flip($data['items']));
        if ($data['action'] === 'remind' && ! $items) {
            $notice->update(['status' => 'cancelled']);

            return;
        }
        $subject = $items ? 'Your market checklist' : 'Your private booth details';
        $due = $this->deadline($vendor, $market);
        $plain = $market->name."\n".$market->dateLabel()."\n\n".($items ? 'Still needed · '.implode(', ', $items)."\n" : '')
            .($due ? 'Due '.$due."\n" : '')."\n".'Open your private booth page. Keep this link to yourself.'."\n";
        if ($vendor->maker_id) {
            $plain .= 'Sign in with your shop owner account first. Your offer also appears in Markets and shows on your maker dashboard.'."\n";
        }
        $url = preg_replace('/^http:/', 'https:', $vendor->privateUrl());
        $html = MarketplaceMailBrand::preview()
            ? view('emails.basket-booth', compact('market', 'items', 'subject', 'due', 'url', 'vendor'))->render()
            : '<p>'.nl2br(e($plain)).'</p><a href="'.e($url).'">Review booth details</a>';
        try {
            $response = $transport->email($data['recipient'], $subject, $plain.$url, $html, $notice->uuid);
            $notice->update(['status' => $response->successful() ? 'submitted' : 'failed']);
        } catch (ConnectionException) {
            $notice->update(['status' => 'unverified']);
        }
    }

    private function scheduleActive(VendorAccount $vendor, array $data): bool
    {
        $settings = app(VendorDesk::class)->settings($vendor->market_id);

        return ($settings['owner'] ?? null) === $data['owner'] && in_array('email', $settings['channels'], true)
            && $this->slot($vendor, $vendor->market, $settings['schedule']) === $data['slot'];
    }

    private function slot(VendorAccount $vendor, Market $market, array $schedule): ?string
    {
        $due = $vendor->hold_until ?? ($vendor->due_on ? \Illuminate\Support\Carbon::parse($vendor->due_on->toDateString().' 09:00', $market->timezone) : null);
        if (! $due) {
            return null;
        }
        $seconds = now()->timestamp - $due->timestamp;
        $step = match (true) {
            $seconds >= -86400 && $seconds < 0 => 'before',
            $seconds >= 0 && $seconds < 86400 => 'due',
            $seconds >= 86400 && $seconds < 172800 => 'after',
            default => null,
        };

        return in_array($step, $schedule, true) ? $step.'-'.$due->timestamp : null;
    }

    public function run(): void
    {
        if (! config('marketplace.enabled')) {
            return;
        }
        $scheduled = Operation::where('kind', VendorDesk::SETTINGS)->where('status', 'scheduled')->select('subject_id');
        $candidates = VendorAccount::whereIn('status', VendorAccount::ACTIVE)
            ->where(fn ($q) => $q->where('hold_until', '<=', now())->orWhereIn('market_id', $scheduled))
            ->whereHas('market', fn ($q) => $q->whereNull('superseded_by_market_id')->where('status', 'published')->where('ends_at', '>', now()));
        foreach ($candidates->select('id', 'market_id')->lazyById(100) as $row) {
            try {
                DB::transaction(function () use ($row) {
                    $market = Market::whereNull('superseded_by_market_id')->where('status', 'published')->where('ends_at', '>', now())
                        ->lockForUpdate()->find($row->market_id);
                    $vendor = VendorAccount::lockForUpdate()->find($row->id);
                    if (! $market || ! $vendor?->active()) {
                        return;
                    }
                    $settings = app(VendorDesk::class)->settings($market->id);
                    $policy = $vendor->details['overdue'] ?? 'manual';
                    if ($vendor->status === 'invited' && $vendor->hold_until?->lte(now()) && ! $vendor->paid_cents
                        && in_array($policy, ['release', 'waitlist'], true) && $vendor->balanceCents() > 0
                        && $this->authorized($market->id, $vendor->details['policy_owner'] ?? 0)) {
                        app(VendorRoster::class)->release($vendor, $policy === 'waitlist' ? 'waitlisted' : 'expired');
                        Audit::create(['action' => 'market.vendor_expired', 'subject_id' => $market->id,
                            'details' => ['vendor_id' => $vendor->id, 'policy' => $policy]]);

                        return;
                    }
                    $slot = $this->slot($vendor, $market, $settings['schedule']);
                    $items = $vendor->outstanding();
                    if (! $slot || ! $items || isset($vendor->details['sent'][$slot]) || ! $this->authorized($market->id, $settings['owner'])) {
                        return;
                    }
                    $channels = array_filter($settings['channels'], fn ($channel) => $channel === 'email'
                        ? $this->emailEnabled() && $vendor->billingEmail() : $vendor->maker_id && $vendor->maker?->status === 'approved');
                    if ($channels) {
                        $this->send($market, $vendor, array_values($channels), array_keys($items), $settings['owner'], 'remind', $slot);
                    }
                }, 3);
            } catch (ValidationException|HttpExceptionInterface $e) {
                // Keep a place on hold during an unresolved invoice or a reminder cooling period.
                if ($e instanceof HttpExceptionInterface && ! in_array($e->getStatusCode(), [409, 422], true)) {
                    throw $e;
                }
            }
        }
        foreach (Operation::where('kind', self::MAIL)->where('status', 'queued')->where('created_at', '<', now()->subMinutes(10))->lazyById(100) as $notice) {
            DeliverVendorNotice::dispatch($notice->id);
        }
    }
}
