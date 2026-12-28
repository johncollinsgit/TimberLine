<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** A bulletin never edits the market schedule, closes applications or starts a refund. */
final class MarketWeather
{
    private const PUBLIC = 'mm_date_weather';

    private const PRIVATE = 'mm_vendor_weather';

    public function __construct(private MarketNotices $notices, private MakerPlus $plus, private MarketplaceMemberTexts $texts) {}

    public function market(int $date, bool $write = false): Market
    {
        $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('ends_at', '>', now())
            ->when($write, fn ($q) => $q->lockForUpdate())->findOrFail($date);
        abort_if($this->notices->cancelled($market), 409);

        return $market;
    }

    public function latest(Market $market, bool $vendors = false): ?Operation
    {
        if ($market->ends_at->isPast()) {
            return null;
        }
        $notice = Operation::where('subject_id', $market->id)->where('kind', $vendors ? self::PRIVATE : self::PUBLIC)
            ->latest('id')->first(['id', 'payload', 'status', 'created_at']);

        return $notice && in_array($notice->status, ['queued', 'posted'], true)
            && $notice->payload['version'] === MarketChangeAlerts::version($market) ? $notice : null;
    }

    /** Freeze membership and contact fingerprints at preview. Never expose a roster of shoppers to the host. */
    private function audience(Market $market, bool $vendors): Collection
    {
        $date = $market->id;
        $ids = MarketAudience::vendors($date)->pluck('identity_id');
        $orders = collect();
        if (! $vendors) {
            $orders = app(PaidMarketAttendance::class)->pickups()->where('marketplace_event_pickup_lines.market_id', $date)
                ->where('marketplace_event_pickup_lines.status', '!=', 'collected')->whereNull('collected_at')
                ->join('marketplace_order_lines as lines', 'lines.id', '=', 'marketplace_event_pickup_lines.order_line_id')
                ->join('marketplace_orders as orders', 'orders.id', '=', 'lines.order_id')
                ->whereNull('lines.fulfilled_at')->orderBy('orders.id')
                ->get(['orders.identity_id', 'orders.id as order_id', 'orders.email_hash'])->keyBy('identity_id');
            $roster = $market->makers()->wherePivot('status', 'approved')->where('marketplace_makers.status', 'approved')
                ->select('marketplace_makers.id')->getQuery();
            $ids = $ids->merge(Membership::where('role', 'owner')->where('active', true)->whereIn('maker_id', $roster)->pluck('identity_id'))
                ->merge(MarketAudience::team($date)->pluck('identity_id'))
                ->merge(DB::table('marketplace_market_rsvps')->where('market_id', $date)->pluck('identity_id'))
                ->merge($orders->keys());
        }
        $mail = $this->plus->eventEmailReady();
        $sms = $this->texts->ready();

        return DB::table('marketplace_identities as person')->whereIntegerInRaw('person.id', $ids->unique()->all())->where('person.active', true)
            ->leftJoin('marketplace_alert_phones as phone', 'person.id', '=', 'phone.identity_id')
            ->leftJoin('marketplace_saved_events as saved', fn ($join) => $join->on('person.id', '=', 'saved.identity_id')->where('saved.market_id', $date))
            ->orderBy('person.id')->get(['person.id', 'person.email', 'saved.email_change_watch', 'phone.phone', 'phone.consented_at', 'phone.events_at'])
            ->mapWithKeys(function ($row) use ($orders, $sms, $mail) {
                $order = $orders->get($row->id);
                $email = hash('sha256', $row->email);

                return [$row->id => [
                    'order' => $order?->email_hash === $email ? $order->order_id : null,
                    'email' => $mail && $row->email_change_watch ? hash('sha256', $email.$row->email_change_watch) : null,
                    'text' => $sms && $row->phone && $row->consented_at && $row->events_at
                        ? hash('sha256', $row->phone.$row->consented_at.$row->events_at) : null,
                ]];
            });
    }

    private function proof(Market $market, Identity $sender, bool $vendors, string $body, Collection $people, int $expires): string
    {
        return $expires.'.'.hash_hmac('sha256', json_encode([$expires, $market->id, $sender->id, $vendors, $body,
            $market->name, MarketChangeAlerts::version($market), $people], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function preview(Market $market, Identity $sender, bool $vendors, string $body): array
    {
        $people = $this->audience($market, $vendors);

        return [
            'body' => $body, 'vendors' => $vendors, 'people' => $people->count(),
            'email' => $people->whereNotNull('email')->count(), 'text' => $people->whereNotNull('text')->count(),
            'proof' => $this->proof($market, $sender, $vendors, $body, $people, now()->addMinutes(10)->timestamp),
        ];
    }

    public function publish(Market $date, Identity $sender, bool $vendors, string $body, string $proof): void
    {
        DB::transaction(function () use ($date, $sender, $vendors, $body, $proof) {
            $market = $this->market($date->id, true);
            abort_unless(MarketAudience::team($market->id)->where('identity_id', $sender->id)->lockForUpdate()->first(), 403);
            $people = $this->audience($market, $vendors);
            $expires = (int) Str::before($proof, '.');
            if ($expires <= now()->timestamp || ! hash_equals($this->proof($market, $sender, $vendors, $body, $people, $expires), $proof)) {
                throw ValidationException::withMessages(['proof' => 'The preview expired or changed. Review the audience again.']);
            }
            $row = Operation::firstOrCreate(['uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'markets/weather/'.$proof)->toString()],
                ['kind' => $vendors ? self::PRIVATE : self::PUBLIC, 'subject_id' => $market->id, 'status' => 'queued', 'connection_id' => 0,
                    'payload' => ['body' => $body, 'sender' => $sender->id, 'version' => MarketChangeAlerts::version($market)], 'result' => $people->all()]);
            if (! $row->wasRecentlyCreated) {
                return;
            }
            $notices = app(MarketplaceNotifications::class);
            foreach ($people as $id => $contact) {
                $notices->weather($id, $market, $row->id, $vendors, $contact['order'], $body);
            }
        }, 3);
    }

    /** Recheck eligibility on every sweep. Only a provider refusal with no delivery record is retried. */
    public function run(): void
    {
        $queued = Operation::whereIn('kind', [self::PUBLIC, self::PRIVATE])->where('status', 'queued');
        foreach ($queued->lazyById(25) as $notice) {
            $vendors = $notice->kind === self::PRIVATE;
            $market = Market::find($notice->subject_id);
            $current = $market && $market->status === 'published' && $market->ends_at->isFuture() && ! $this->notices->cancelled($market)
                && $notice->created_at->gt(now()->subDay()) && MarketChangeAlerts::version($market) === $notice->payload['version']
                && $this->latest($market, $vendors)?->is($notice);
            if (! $current) {
                $notice->update(['status' => 'expired', 'result' => null]);

                continue;
            }
            $targets = $this->audience($market, $vendors);
            $retry = false;
            foreach ($notice->result as $id => $before) {
                $now = $targets->get($id);
                if (! $now || $now['order'] !== $before['order']) {
                    continue;
                }
                $url = match (true) {
                    $vendors => route('marketplace.public.account', ['role' => 'customer', 'return_to' => 'questions-vendors-'.$market->id]),
                    filled($now['order']) => route('marketplace.public.account.order', $now['order']),
                    default => route('marketplace.public.market.questions', [$market->id, 'public']),
                };
                $message = Str::limit($market->name, 50).' · '.$market->starts_at->timezone($market->timezone)->format('M j').' · '
                    .($vendors ? 'New vendor update. Sign in to view it.' : $notice->payload['body']);
                $key = 'weather-'.$notice->id;
                $attempted = [];
                if ($now['text'] && $now['text'] === $before['text']) {
                    $this->texts->send($id, 'events', $key.'-sms', $message.' '.$url, $notice->created_at);
                    $attempted[] = $key.'-sms';
                }
                if ($now['email'] && $now['email'] === $before['email']) {
                    $recipient = Identity::where('active', true)->find($id);
                    $watch = DB::table('marketplace_saved_events')->where(['identity_id' => $id, 'market_id' => $market->id])->value('email_change_watch');
                    if ($recipient && $watch && $now['email'] === hash('sha256', hash('sha256', $recipient->email).$watch)) {
                        $unsubscribe = URL::signedRoute('marketplace.public.plus.unsubscribe', ['member' => $id]);
                        $plain = $message."\n".$url."\n\nUnsubscribe from event emails: ".$unsubscribe;
                        $html = view('emails.marketplace-weather', compact('url', 'message', 'unsubscribe') + ['order' => $now['order']])->render();
                        app(MarketplaceEventAlerts::class)->memberEmail($id, $key.'-email', $recipient->email, 'Weather update · '.$market->name, $plain, $html);
                        $attempted[] = $key.'-email';
                    }
                }
                if ($attempted && DB::table('marketplace_alert_deliveries')->where('identity_id', $id)->whereIn('delivery_key', $attempted)->count() < count($attempted)) {
                    $retry = true;
                }
            }
            if (! $retry) {
                $notice->update(['status' => 'posted', 'result' => null]);
            }
        }
    }
}
