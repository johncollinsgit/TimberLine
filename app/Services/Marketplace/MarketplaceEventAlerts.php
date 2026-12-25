<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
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

        app(MarketChangeAlerts::class)->run();
        app(MarketWeather::class)->run();
        app(MarketReminders::class)->emails($this);
        app(MarketApplicationAlerts::class)->run();
        $local = now(config('marketplace.timezone'));
        if (config('marketplace_alerts.email_enabled') && $local->isMonday() && $local->hour >= 9 && $local->hour < 18) {
            DB::table('marketplace_alert_subscriptions')->select('identity_id')->distinct()->chunkById(100, function ($members) use ($local) {
                foreach ($members as $member) {
                    $this->digest($member->identity_id, $local);
                }
            }, 'identity_id');
        }
        if ($this->transport->smsReady()) {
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
    }

    private function digest(int $member, \Carbon\CarbonInterface $now): void
    {
        $email = Identity::where('active', true)->whereKey($member)->value('email');
        if (! $email) {
            return;
        }
        $items = $this->plus->subscribed($member)->where('event.starts_at', '>=', now())->where('event.starts_at', '<', $now->copy()->startOfWeek()->addWeek()->utc())->get();
        if ($items->isEmpty()) {
            return;
        }
        $unsubscribe = URL::signedRoute('marketplace.public.plus.unsubscribe', ['member' => $member]);
        $groups = $items->groupBy('market_id');
        $content = view('emails.marketplace-event-digest', compact('groups', 'unsubscribe'))->render();
        $plain = "Market Monday\nYour makers at market this week\n\n".$groups->map(function ($rows) {
            $first = $rows->first();

            return $first->name.' · '.Carbon::parse($first->starts_at)->timezone($first->timezone)->format('D, M j, g:i a T')."\n".$first->address."\n".$rows->map(fn ($row) => $row->maker_name.($row->booth ? ' · Booth '.$row->booth : ''))->implode("\n")."\n".route('marketplace.public.markets.show', $first->slug);
        })->implode("\n\n")."\n\nUnsubscribe: ".$unsubscribe;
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
            ->where('identity_id', $member)->where('member.active', true)->whereNotNull('consented_at')->value('phone');
        if (! $save || ! $phone) {
            return;
        }
        $original = json_decode($save->maker_ids, true);
        $rows = $this->plus->appearances()->where('event.id', $id)->when($original, fn ($q) => $q->whereIn('maker.id', $original))->get();
        if ($original && $rows->isEmpty()) {
            return;
        }
        $start = $event->starts_at->copy()->timezone($event->timezone);
        $body = MarketplaceMailBrand::name().': '.$event->name.' is tomorrow at '.$start->format('g:i a T').'. '.route('marketplace.public.markets.show', $event->slug).' Reply STOP to unsubscribe.';
        $this->dispatch($member, 'event-'.$id.'-'.$start->toDateString(), 'sms', $rows->pluck('maker_id'), function (string $ref) use ($phone, $body) {
            return $this->transport->sms(Crypt::decryptString($phone), $body, $ref);
        });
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

    public function receipt(string $channel, string $ref, string $status, ?string $providerId = null): void
    {
        $state = match ($status) {
            'delivered' => 'delivered',
            'bounce', 'dropped', 'failed', 'undelivered' => 'failed',
            default => null,
        };
        if ($state && Str::isUuid($ref)) {
            DB::table('marketplace_alert_deliveries')->where(['delivery_ref' => $ref, 'channel' => $channel])
                ->when($providerId, fn ($q) => $q->where(fn ($r) => $r->where('provider_id', $providerId)->orWhereNull('provider_id')))
                ->whereIn('state', ['pending', 'accepted', 'unknown'])->update(['state' => $state, 'updated_at' => now()]);
        }
    }
}
