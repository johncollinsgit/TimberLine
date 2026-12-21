<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class MarketChangeAlerts
{
    // Each saved channel records the public schedule at opt-in. The nonce distinguishes
    // later consent or a return to the same schedule from an older queued delivery.
    private const COLUMNS = ['email' => 'email_change_watch', 'sms' => 'sms_change_watch'];

    public function __construct(private MarketplaceAlertTransport $transport) {}

    private function enabled(string $channel): bool
    {
        return config('marketplace.enabled') && config('marketplace_alerts.'.$channel.'_enabled') &&
            ($channel !== 'sms' || $this->transport->smsReady());
    }

    public static function version(Market $event): string
    {
        return hash('sha256', json_encode($event->only(['status', 'superseded_by_market_id', 'starts_at', 'ends_at', 'timezone', 'address']), JSON_THROW_ON_ERROR));
    }

    public function preference(Identity $member, int $marketId, string $channel, bool $enable, ?string $revision = null): void
    {
        $column = self::COLUMNS[$channel];
        DB::transaction(function () use ($member, $marketId, $channel, $enable, $column, $revision) {
            $texts = $channel === 'sms' ? app(MakerPlus::class) : null;
            $phone = $texts?->lockForEventTexts($member->id, $enable, $revision);
            $market = Market::findOrFail($marketId);
            if ($enable) {
                abort_unless(config('marketplace.enabled') && ($channel === 'sms' || $this->enabled($channel)) && $market->status === 'published' && ! $market->superseded_by_market_id && $market->ends_at->isFuture(), 422);
            }
            $saved = DB::table('marketplace_saved_events')->where(['identity_id' => $member->id, 'market_id' => $marketId]);
            $row = (clone $saved)->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($enable !== filled($row->$column)) {
                $texts?->recordEventTexts($phone, $marketId, 'schedule', $enable);
                $saved->update([$column => $enable ? self::version($market).':'.Str::random(16) : null]);
            }
        }, 3);
    }

    public function run(?int $marketId = null): void
    {
        $channels = array_filter(array_keys(self::COLUMNS), fn ($channel) => $this->enabled($channel));
        if (! $channels) {
            return;
        }
        $watched = DB::table('marketplace_saved_events')->select('market_id')->where(function ($q) use ($channels) {
            foreach ($channels as $channel) {
                $q->orWhereNotNull(self::COLUMNS[$channel]);
            }
        });
        // Comparing the public schedule covers both staff edits and imported calendar changes.
        $recent = now()->subDay();
        $events = Market::whereIn('id', $watched)->when($marketId, fn ($q) => $q->whereKey($marketId))
            ->where(fn ($q) => $q->where('ends_at', '>=', $recent)->orWhere('updated_at', '>=', $recent));
        foreach ($events->lazyById(100) as $event) {
            $version = self::version($event);
            foreach ($channels as $channel) {
                $column = self::COLUMNS[$channel];
                $rows = DB::table('marketplace_saved_events')->where('market_id', $event->id)->whereNotNull($column)->where($column, 'not like', $version.':%');
                foreach ($rows->lazyById(100, 'identity_id') as $row) {
                    DB::transaction(function () use ($event, $version, $channel, $column, $row) {
                        $watch = $version.':'.Str::random(16);
                        $updated = DB::table('marketplace_saved_events')->where(['identity_id' => $row->identity_id, 'market_id' => $event->id, $column => $row->$column])->update([$column => $watch]);
                        if ($updated) {
                            DB::table('marketplace_alert_deliveries')->insert(['identity_id' => $row->identity_id, 'channel' => $channel,
                                'delivery_key' => 'change:'.$event->id.':'.$channel.':'.$watch, 'delivery_ref' => (string) Str::uuid(),
                                'state' => 'queued', 'maker_ids' => '[]', 'created_at' => now(), 'updated_at' => now()]);
                        }
                    }, 3);
                }
            }
        }
        $queue = DB::table('marketplace_alert_deliveries')->where('state', 'queued')->whereIn('channel', $channels)->where('delivery_key', 'like', $marketId ? 'change:'.$marketId.':%' : 'change:%');
        foreach ($queue->lazyById(100) as $delivery) {
            $this->send($delivery);
        }
    }

    private function send(object $delivery): void
    {
        [, $marketId, $channel, $watch] = explode(':', $delivery->delivery_key, 4);
        $record = DB::table('marketplace_alert_deliveries')->where('id', $delivery->id);
        $contact = DB::transaction(function () use ($delivery, $marketId, $channel, $watch, $record) {
            $recipient = Identity::where('active', true)->find($delivery->identity_id);
            $event = Market::find($marketId);
            $phone = $channel === 'sms' ? DB::table('marketplace_alert_phones')->where('identity_id', $delivery->identity_id)->whereNotNull('consented_at')->lockForUpdate()->value('phone') : null;
            $save = DB::table('marketplace_saved_events')->where(['market_id' => $marketId, 'identity_id' => $delivery->identity_id])->lockForUpdate()->first();
            $column = self::COLUMNS[$channel];
            $current = $recipient && $event && $save && $watch === $save->$column && str_starts_with($watch, self::version($event).':')
                && ($channel !== 'sms' || $phone) && ($event->ends_at->gte(now()->subDay()) || $event->updated_at->gte(now()->subDay()));
            $claimed = (clone $record)->where('state', 'queued')->update(['state' => $current ? 'pending' : 'cancelled', 'updated_at' => now()]);

            return $current && $claimed ? [$recipient, $event, $phone] : null;
        }, 3);
        if (! $contact) {
            return;
        }
        [$recipient, $event, $phone] = $contact;
        $published = $event->status === 'published' && ! $event->superseded_by_market_id;
        $message = match (true) {
            $event->status === 'cancelled' => $event->name.' was cancelled.',
            ! $published => 'A saved market date is no longer publicly listed.',
            default => $event->name.' was updated. '.$event->starts_at->timezone($event->timezone)->format('M j, Y · g:i a T').' to '.
                $event->ends_at->timezone($event->timezone)->format('M j, g:i a T').'. '.$event->address,
        };
        $link = $published ? route('marketplace.public.markets.show', $event->slug) : route('marketplace.public.plus.preferences');
        try {
            if ($channel === 'sms') {
                $response = $this->transport->sms(Crypt::decryptString($phone), MarketplaceMailBrand::name().': '.Str::limit($message, 450).' '.$link.' Reply STOP to opt out.', $delivery->delivery_ref);
            } else {
                $unsubscribe = URL::signedRoute('marketplace.public.plus.unsubscribe', ['member' => $recipient->id]);
                $plain = $message."\n".$link."\n\nUnsubscribe from all event emails: ".$unsubscribe;
                $html = MarketplaceMailBrand::preview()
                    ? view('emails.basket-date-change', ['notice' => $message, 'url' => $link, 'unsubscribe' => $unsubscribe])->render()
                    : '<p>'.e($message).'</p><p><a href="'.e($link).'">View your market</a></p><p><a href="'.e($unsubscribe).'">Unsubscribe from all event emails</a></p>';
                $response = $this->transport->email($recipient->email, 'A saved market date changed', $plain, $html, $delivery->delivery_ref);
            }
        } catch (ConnectionException) {
            (clone $record)->where('state', 'pending')->update(['state' => 'unknown', 'updated_at' => now()]);

            return;
        }
        $state = match (true) {
            $response->successful() => 'accepted', $response->status() === 429 => 'queued', $response->serverError() => 'unknown', default => 'failed',
        };
        $record->where('state', 'pending')->update(['state' => $state, 'provider_id' => $channel === 'sms' ? $response->json('sid') : $response->header('X-Message-Id'), 'updated_at' => now()]);
    }
}
