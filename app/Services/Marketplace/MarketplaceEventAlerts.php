<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class MarketplaceEventAlerts
{
    public function __construct(private MakerPlus $plus) {}

    public function run(): void
    {
        $local = now(config('marketplace.timezone'));
        if (config('marketplace_alerts.email_enabled') && $local->isMonday() && $local->hour >= 9 && $local->hour < 18) {
            DB::table('marketplace_alert_subscriptions')->select('identity_id')->distinct()->chunkById(100, function ($members) use ($local) {
                foreach ($members as $member) {
                    $this->digest($member->identity_id, $local);
                }
            }, 'identity_id');
        }
        if (config('marketplace_alerts.sms_enabled') && filled(config('marketplace_alerts.messaging_service'))) {
            Market::where('status', 'published')->whereNull('superseded_by_market_id')
                ->whereBetween('starts_at', [now(), now()->addDays(3)])->whereIn('id', DB::table('marketplace_saved_events')->select('market_id')->where('text_reminder', true))
                ->eachById(function (Market $event) {
                    $local = now($event->timezone);
                    if ($local->hour < 10 || $local->hour >= 18 || ! $local->copy()->addDay()->isSameDay($event->starts_at->copy()->timezone($event->timezone))) {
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
            return Http::withToken(config('services.sendgrid.api_key'))->timeout(12)->post('https://api.sendgrid.com/v3/mail/send', [
                'from' => ['email' => config('marketplace_alerts.from'), 'name' => 'Markets & Makers'],
                'reply_to' => ['email' => config('marketplace_alerts.reply_to')],
                'subject' => 'Market Monday · Your makers at market this week',
                'personalizations' => [['to' => [['email' => $email]], 'custom_args' => ['mm_plus_delivery' => $ref]]],
                'content' => [['type' => 'text/plain', 'value' => $plain], ['type' => 'text/html', 'value' => $content]],
            ]);
        });
    }

    private function remind(int $member, int $id): void
    {
        $event = Market::where('status', 'published')->whereNull('superseded_by_market_id')->find($id);
        if (! $event || ! now($event->timezone)->addDay()->isSameDay($event->starts_at->copy()->timezone($event->timezone))) {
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
        $body = 'Markets & Makers: '.$event->name.' is tomorrow at '.$start->format('g:i a T').'. '.route('marketplace.public.markets.show', $event->slug).' Reply STOP to unsubscribe.';
        $this->dispatch($member, 'event-'.$id.'-'.$start->toDateString(), 'sms', $rows->pluck('maker_id'), function (string $ref) use ($phone, $body) {
            $sid = config('marketing.twilio.account_sid');

            return Http::asForm()->withBasicAuth($sid, config('marketing.twilio.auth_token'))->timeout(12)
                ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json', [
                    'To' => Crypt::decryptString($phone), 'From' => config('marketplace.support_phone'),
                    'MessagingServiceSid' => config('marketplace_alerts.messaging_service'), 'Body' => $body,
                    'StatusCallback' => route('marketplace.public.phone.alert-status', $ref),
                ]);
        });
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

    public function receipt(string $channel, string $ref, string $status): void
    {
        $state = match ($status) {
            'delivered' => 'delivered',
            'bounce', 'dropped', 'failed', 'undelivered' => 'failed',
            default => null,
        };
        if ($state && Str::isUuid($ref)) {
            DB::table('marketplace_alert_deliveries')->where(['delivery_ref' => $ref, 'channel' => $channel])
                ->whereIn('state', ['pending', 'accepted', 'unknown'])->update(['state' => $state, 'updated_at' => now()]);
        }
    }
}
