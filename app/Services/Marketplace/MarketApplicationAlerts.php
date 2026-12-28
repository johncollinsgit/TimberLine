<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\MakerApplication;
use App\Models\Marketplace\Market;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MarketApplicationAlerts
{
    private const TABLE = 'marketplace_application_alerts';

    public function __construct(private MakerPlus $plus, private MarketplaceAlertTransport $transport) {}

    private function key(Identity $member, int $marketId, int $makerId): array
    {
        return ['identity_id' => $member->id, 'market_id' => $marketId, 'maker_id' => $makerId];
    }

    private function fingerprint(string $contact): string
    {
        return hash_hmac('sha256', $contact, config('app.key'));
    }

    public function settings(Identity $member, int $marketId, int $makerId): array
    {
        $key = $this->key($member, $marketId, $makerId);
        $row = DB::table(self::TABLE)->where($key)->first();
        try {
            $phone = $this->plus->textSettings($member->id);
        } catch (DecryptException) {
            $phone = null;
        }
        $events = isset($phone['choices']['events']);
        $email = $this->fingerprint($member->email);
        $bound = $row?->text_at && $events && $row->text_hash === $this->fingerprint((string) DB::table('marketplace_alert_phones')
            ->where('identity_id', $member->id)->value('phone'));
        $revision = $this->fingerprint(json_encode([$key, $row?->email_hash, $row?->text_hash, $row?->updated_at, $email, $phone['revision'] ?? null], JSON_THROW_ON_ERROR));

        return [
            'revision' => $revision, 'email' => $row?->email_at && $row->email_hash === $email,
            'text' => $bound, 'ending' => $events ? $phone['ending'] : null,
            'emailReady' => $this->plus->eventEmailReady(), 'textReady' => $this->transport->smsReady(),
        ];
    }

    /** Called inside the application transaction, after owner authorization. Never change global choices. */
    public function save(Identity $member, MakerApplication $entry, array $data): void
    {
        $key = $this->key($member, $entry->market_id, $entry->maker_id);
        $phone = DB::table('marketplace_alert_phones')->where('identity_id', $member->id)->lockForUpdate()->first();
        $row = DB::table(self::TABLE)->where($key)->lockForUpdate()->first();
        $settings = $this->settings($member, $entry->market_id, $entry->maker_id);
        $email = ! empty($data['alert_email']);
        $text = ! empty($data['alert_text']);
        if (! hash_equals($settings['revision'], $data['alert_revision'])
            || ($email && ! $settings['emailReady'] && ! $settings['email'])
            || ($text && (! $settings['ending'] || (! $settings['textReady'] && ! $settings['text'])))) {
            throw ValidationException::withMessages(['alert_revision' => 'Your alert settings changed. Review them and try again.']);
        }
        if ($email === $settings['email'] && $text === $settings['text']) {
            return;
        }
        DB::table(self::TABLE)->updateOrInsert($key, [
            'email_at' => $email ? ($settings['email'] ? $row->email_at : now()) : null,
            'email_hash' => $email ? $this->fingerprint($member->email) : null,
            'text_at' => $text ? ($settings['text'] ? $row->text_at : now()) : null,
            'text_hash' => $text ? $this->fingerprint($phone->phone) : null,
            'audit_id' => null, 'changed_at' => null, 'created_at' => $row?->created_at ?? now(), 'updated_at' => now(),
        ]);
        Audit::create(['identity_id' => $member->id, 'subject_id' => $entry->market_id, 'action' => 'market.application_alerts',
            'details' => ['maker_id' => $entry->maker_id, 'email' => $email, 'text' => $text]]);
    }

    /** Only the latest public decision matters. A score, private draft or jury note never goes to a provider. */
    public function changed(MakerApplication $entry, Audit $audit): void
    {
        DB::table(self::TABLE)->where('market_id', $entry->market_id)->where('maker_id', $entry->maker_id)
            ->where(fn ($q) => $q->whereNotNull('email_at')->orWhereNotNull('text_at'))
            ->update(['audit_id' => $audit->id, 'changed_at' => $audit->created_at]);
    }

    public function run(): void
    {
        if (! MarketApplications::previewEnabled() || (! $this->plus->eventEmailReady() && ! $this->transport->smsReady())) {
            return;
        }
        $changes = DB::table(self::TABLE)->whereBetween('changed_at', [now()->subDay(), now()])->whereNotNull('audit_id');
        foreach ($changes->lazyById(100) as $row) {
            if ($this->deliver($row)) {
                // Another decision may have been recorded while the previous one was in flight.
                DB::table(self::TABLE)->where('id', $row->id)->where('audit_id', $row->audit_id)->update(['changed_at' => null]);
            }
        }
    }

    private function deliver(object $row): bool
    {
        $member = Identity::where('active', true)->find($row->identity_id);
        $market = Market::where('status', 'published')->whereNull('superseded_by_market_id')->where('starts_at', '>', now())->find($row->market_id);
        $entry = MakerApplication::find(MakerApplication::keyFor($row->market_id, $row->maker_id));
        $audit = Audit::find($row->audit_id);
        if (! $member || ! $market || ! $entry?->submitted_at || ! $audit || $audit->details['status'] !== $entry->status) {
            return true;
        }
        $maker = $this->plus->ownedShops($member)->find($row->maker_id);
        if (! $maker) {
            return true;
        }
        app(MarketNotices::class)->attach($market->newCollection([$market]));
        if ($market->hasCancellationNotice) {
            return true;
        }
        $key = 'application-'.$audit->id;
        $status = MakerApplication::STATES[$entry->status];
        $url = route('marketplace.public.applications.apply', ['marketId' => $market->id, 'maker' => $maker->id]);
        $message = Str::limit(Str::squish($market->name), 55).' · '.$status;
        $current = DB::table(self::TABLE)->where('id', $row->id)->where('audit_id', $row->audit_id);
        $attempted = [];
        if ($this->plus->eventEmailReady() && $row->email_at && $row->email_hash === $this->fingerprint($member->email)
            && (clone $current)->where('email_hash', $row->email_hash)->exists()) {
            $unsubscribe = URL::signedRoute('marketplace.public.plus.unsubscribe', ['member' => $member->id]);
            $html = view('emails.marketplace-application-update', compact('market', 'maker', 'status', 'url', 'unsubscribe'))->render();
            $plain = $maker->name.' · '.$message."\n".$url."\n\nUnsubscribe from event emails: ".$unsubscribe;
            $attempted[] = $key.'-email';
            app(MarketplaceEventAlerts::class)->memberEmail($member->id, $key.'-email', $member->email, 'Maker application · '.$status, $plain, $html);
        }
        if ($this->transport->smsReady() && $row->text_at && (clone $current)->where('text_hash', $row->text_hash)->exists()) {
            $phone = DB::table('marketplace_alert_phones')->where('identity_id', $member->id)->value('phone');
            if ($phone && $row->text_hash === $this->fingerprint($phone)) {
                $attempted[] = $key.'-sms';
                app(MarketplaceMemberTexts::class)->send($member->id, 'events', $key.'-sms', $message.'. '.$url, Carbon::parse($row->changed_at));
            }
        }

        // A rate limit releases only the refused channel's claim. The next sweep rechecks consent.
        return ! $attempted || DB::table('marketplace_alert_deliveries')->where('identity_id', $member->id)
            ->whereIn('delivery_key', $attempted)->count() === count($attempted);
    }
}
