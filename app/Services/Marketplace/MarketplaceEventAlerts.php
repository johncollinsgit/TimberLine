<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class MarketplaceEventAlerts
{
    public function __construct(private MakerPlus $plus, private MarketplaceAlertTransport $transport) {}

    public function run(): void
    {
        if (! config('marketplace.enabled')) {
            return;
        }

        if (config('marketplace_alerts.email_enabled') || config('marketplace_alerts.sms_enabled')) {
            app(MarketChangeAlerts::class)->run();
            app(MarketWeather::class)->run();
            app(MarketApplicationAlerts::class)->run();
        }
        app(MarketReminders::class)->emails($this);
        $local = now(config('marketplace.timezone'));
        if ($this->plus->digestReady() && $local->isMonday() && $local->hour >= 9 && $local->hour < 18) {
            DB::table('marketplace_alert_subscriptions')->select('identity_id')->distinct()->chunkById(100, function ($members) use ($local) {
                foreach ($members as $member) {
                    $this->digest($member->identity_id, $local);
                }
            }, 'identity_id');
        }
        if ($this->transport->reminderSmsReady()) {
            Market::where('status', 'published')->whereNull('superseded_by_market_id')
                ->whereBetween('starts_at', [now(), now()->addDays(3)])->whereIn('id', DB::table('marketplace_saved_events')->select('market_id')->where('text_reminder', true))
                ->eachById(function (Market $event) {
                    if (! app(MarketReminders::class)->due($event)) {
                        return;
                    }
                    DB::table('marketplace_saved_events')->where('market_id', $event->id)->where('text_reminder', true)->chunkById(100, function ($saves) use ($event) {
                        foreach ($saves as $save) {
                            $this->remind($save->identity_id, $event->id);
                        }
                    }, 'identity_id');
                });
        }
        app(MakerSetupReminder::class)->deliver($this);
    }

    private function digest(int $member, \Carbon\CarbonInterface $now): void
    {
        $email = Identity::where('active', true)->whereKey($member)->value('email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || DB::table('marketplace_alert_deliveries')
            ->where('identity_id', $member)->where('delivery_key', 'week-'.$now->toDateString())->exists()) {
            return;
        }
        $items = $this->plus->subscribed($member)->whereIn('maker.id', ReminderChoices::digestMakers($member, $email))
            ->where('event.starts_at', '>=', now())->whereColumn('event.ends_at', '>', 'event.starts_at')
            ->where('event.starts_at', '<', $now->copy()->startOfWeek()->addWeek()->utc())->get();
        if ($items->isEmpty()) {
            return;
        }
        $markets = Market::whereIn('id', $items->pluck('market_id'))->where('status', 'published')
            ->whereNull('superseded_by_market_id')->get();
        app(MarketNotices::class)->attach($markets);
        $items = $items->whereIn('market_id', $markets->reject->hasCancellationNotice->modelKeys());
        if ($items->isEmpty()) {
            return;
        }
        $unsubscribe = URL::signedRoute('marketplace.public.plus.unsubscribe', ['member' => $member, 'topic' => 'digest']);
        $groups = $items->groupBy('market_id');
        $content = view('emails.marketplace-event-digest', compact('groups', 'unsubscribe'))->render();
        $plain = "Market Monday\nYour makers at market this week\n\n".$groups->map(function ($rows) {
            $first = $rows->first();

            return $first->name.' · '.Carbon::parse($first->starts_at)->timezone($first->timezone)->format('D, M j, g:i a T')."\n".$first->address."\n".$rows->map(fn ($row) => $row->maker_name.($row->booth ? ' · Booth '.$row->booth : ''))->implode("\n")."\n".route('marketplace.public.markets.show', $first->slug);
        })->implode("\n\n")."\n\nUnsubscribe: ".$unsubscribe;
        if (! $this->plus->digestReady() || ! Identity::whereKey($member)->where('active', true)->where('email', $email)->exists()
            || $items->pluck('maker_id')->diff(ReminderChoices::digestMakers($member, $email))->isNotEmpty()) {
            return;
        }
        $this->dispatch($member, 'week-'.$now->toDateString(), 'email', $items->pluck('maker_id'), function (string $ref) use ($email, $content, $plain) {
            return $this->transport->email($email, 'Market Monday · Your makers at market this week', $plain, $content, $ref);
        });
    }

    private function remind(int $member, int $id): void
    {
        $event = Market::where('status', 'published')->whereNull('superseded_by_market_id')->find($id);
        if (! $event || ! app(MarketReminders::class)->due($event)) {
            return;
        }
        $save = DB::table('marketplace_saved_events')->where(['identity_id' => $member, 'market_id' => $id, 'text_reminder' => true])->first();
        $phone = DB::table('marketplace_alert_phones')->join('marketplace_identities as member', 'member.id', '=', 'identity_id')
            ->where('identity_id', $member)->where('member.active', true)->where('consented_at', '<=', now())->value('phone');
        if (! $save || ! $phone || ReminderChoices::muted($member, $id)) {
            return;
        }
        try {
            $number = Crypt::decryptString($phone);
        } catch (DecryptException) {
            return;
        }
        if (! preg_match('/^\+[1-9]\d{7,14}$/D', $number) || $number === config('marketplace.support_phone')) {
            return;
        }
        $original = json_decode($save->maker_ids, true);
        $rows = $this->plus->appearances()->where('event.id', $id)->when($original, fn ($q) => $q->whereIn('maker.id', $original))->get();
        if ($original && $rows->isEmpty()) {
            return;
        }
        $start = $event->starts_at->copy()->timezone($event->timezone);
        $body = MarketplaceMailBrand::name().': '.$event->name.' is tomorrow at '.$start->format('g:i a T').'. '.route('marketplace.public.markets.show', $event->slug).' Reply STOP to unsubscribe.';
        $this->reminderText($member, 'event-'.$id.'-'.$start->toDateString(), $number, $body, $rows->pluck('maker_id'));
    }

    public function reminderText(int $member, string $key, string $phone, string $body, Collection $makerIds): void
    {
        $this->dispatch($member, $key, 'sms', $makerIds, fn (string $ref) => $this->transport->reminderSms($phone, $body, $ref));
    }

    public function memberText(int $member, string $key, string $phone, string $body): void
    {
        $this->dispatch($member, $key, 'sms', collect(), fn (string $ref) => $this->transport->sms($phone, $body, $ref));
    }

    public function memberEmail(int $member, string $key, string $email, string $subject, string $plain, string $html): void
    {
        $this->dispatch($member, $key, 'email', collect(), fn (string $ref) => $this->transport->email($email, $subject, $plain, $html, $ref));
    }

    public function mondayRoundup(int $member, string $week, string $email, string $plain, string $html): void
    {
        $this->dispatch($member, 'mondays-'.$week, 'email', collect(), fn (string $ref) => $this->transport->email($email, 'Market Mondays · Local markets this week', $plain, $html, $ref));
    }

    public function ownerText(int $member, string $key, string $phone, string $body): void
    {
        $this->dispatch($member, $key, 'sms', collect(), fn (string $ref) => $this->transport->ownerSms($phone, $body, $ref));
    }

    public function pilot(int $member, string $key, string $channel, string $destination, string $subject, string $plain, string $html): void
    {
        ReminderPilot::verify($member, $channel, $destination);
        $this->dispatch($member, $key, $channel, collect(), fn (string $ref) => $channel === 'sms'
            ? $this->transport->pilotSms($member, $destination, $plain, $ref)
            : $this->transport->pilotEmail($member, $destination, $subject, $plain, $html, $ref));
    }

    private function dispatch(int $member, string $key, string $channel, Collection $makerIds, callable $send): void
    {
        $ref = (string) Str::uuid();
        $deliveries = DB::table('marketplace_alert_deliveries');
        if (! (clone $deliveries)->insertOrIgnore([
            'identity_id' => $member, 'delivery_key' => $key, 'delivery_ref' => $ref, 'channel' => $channel,
            'state' => 'pending', 'maker_ids' => $makerIds->map(fn ($id) => (int) $id)->unique()->values()->toJson(), 'created_at' => now(), 'updated_at' => now(),
        ])) {
            return;
        }
        $record = $deliveries->where('delivery_ref', $ref)->where('state', 'pending');
        try {
            $result = $send($ref);
        } catch (ConnectionException $exception) {
            $record->update(['state' => 'unknown', 'updated_at' => now()]);

            return;
        }
        if ($result->status() === 429) {
            // The provider explicitly refused the request. The next sweep rechecks eligibility.
            $record->delete();

            return;
        }
        $record->update(['state' => $result->successful() ? 'accepted' : ($result->serverError() ? 'unknown' : 'failed'),
            'provider_id' => $channel === 'sms' ? $result->json('sid') : $result->header('X-Message-Id'), 'updated_at' => now()]);
    }

    public function receipt(string $channel, string $ref, string $status, ?string $providerId = null): bool
    {
        if (! Str::isUuid($ref)) {
            return false;
        }
        $delivery = DB::table('marketplace_alert_deliveries')->where(['delivery_ref' => $ref, 'channel' => $channel])
            ->when($providerId, fn ($q) => $q->where(fn ($r) => $r->where('provider_id', $providerId)->orWhereNull('provider_id')));
        if (! $delivery->exists()) {
            return false;
        }

        $state = match ($status) {
            'delivered' => 'delivered',
            'bounce', 'dropped', 'failed', 'undelivered' => 'failed',
            default => null,
        };
        if ($state) {
            $delivery->whereIn('state', ['pending', 'accepted', 'unknown'])->update(['state' => $state, 'updated_at' => now()]);
        }

        return true;
    }
}
