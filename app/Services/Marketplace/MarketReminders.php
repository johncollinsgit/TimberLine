<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Market;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class MarketReminders
{
    public function __construct(private MakerPlus $plus, private MarketNotices $notices) {}

    public function settings(Identity $member): array
    {
        $enabled = config('marketplace.enabled') && config('marketplace.market_reminders');
        $phone = $enabled ? $this->plus->textSettings($member->id) : null;
        $plans = $enabled ? DB::table('marketplace_market_rsvps')->where('identity_id', $member->id)
            ->get(['market_id', 'going_at', 'email_reminder', 'text_reminder', 'share_name'])->keyBy('market_id') : collect();

        $events = isset($phone['choices']['events']);
        $texts = $events ? app(MarketRoleTexts::class)->workDates($member->id)->pluck('role.market_id') : collect();
        if ($phone) {
            $texts = $texts->merge(DB::table('marketplace_saved_events')->where('identity_id', $member->id)->where('text_reminder', true)->pluck('market_id'));
        }

        return [
            'friendShares' => CommunityDates::shares($member->id, $plans),
            'linkedTexts' => $texts, 'muted' => $phone ? ReminderChoices::mutedDates($member->id) : collect(), 'emailReady' => $enabled && ReminderChannels::emailReady('day_before_email'),
            'smsReady' => $enabled && app(MarketplaceAlertTransport::class)->reminderSmsReady(),
            'publicName' => $enabled ? self::shareableName(app(MakerCommunity::class)->people()->where('p.identity_id', $member->id)
                ->where('p.discoverable', true)->value('p.public_name')) : null,
            'phone' => $phone, 'events' => $events, 'plans' => $plans,
        ];
    }

    /** A public display name may itself contain contact details. Never offer those for attendance lists. */
    public static function shareableName(?string $name): ?string
    {
        $name = trim((string) $name);

        return $name !== '' && preg_match('/[@<>:\/\x00-\x1f]|(?:\pN[^\pN]*){6}|(?:\w+\.)+[a-z]{2,}\b/iu', $name) === 0 ? $name : null;
    }

    public static function hideName(int $member): void
    {
        CommunityDates::withdrawAll($member);
        DB::table('marketplace_market_rsvps')->where('identity_id', $member)->where('share_name', true)->update(['share_name' => false]);
    }

    private function recipient(Identity $member): string
    {
        return ReminderChoices::fingerprint($member->email);
    }

    /** Changing a preference never moves the original attendance date or subscribes a phone to a topic. */
    public function attend(Identity $member, int $marketId, array $input): void
    {
        DB::transaction(function () use ($member, $marketId, $input) {
            $current = Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            $key = ['identity_id' => $current->id, 'market_id' => $marketId];
            $changes = [];
            $friends = config('marketplace.market_reminders') && isset($input['share_friends']) ? (bool) $input['share_friends'] : null;
            $phone = null;
            if (config('marketplace.market_reminders')) {
                foreach (['email_reminder', 'text_reminder', 'share_name'] as $field) {
                    if (isset($input[$field])) {
                        $changes[$field] = (bool) $input[$field];
                    }
                }
                if (! empty($changes['share_name']) || $friends) {
                    $name = DB::table('marketplace_social_people')->where('identity_id', $current->id)
                        ->where('discoverable', true)->lockForUpdate()->value('public_name');
                    if (self::shareableName($name) === null) {
                        throw ValidationException::withMessages(['share_name' => 'Choose a discoverable community name without contact details before sharing it.']);
                    }
                }
                if (isset($changes['text_reminder'])) {
                    $phone = $this->plus->lockForEventTexts($current->id, $changes['text_reminder'], $input['revision'] ?? null);
                    if ($changes['text_reminder'] && ! $phone->events_at) {
                        throw ValidationException::withMessages(['text_reminder' => 'Turn on Events in your text settings first.']);
                    }
                }
            }
            $table = DB::table('marketplace_market_rsvps');
            $table->insertOrIgnore([...$key, 'going_at' => now()]);
            if ($friends !== null) {
                CommunityDates::share($current->id, $marketId, $friends);
            }
            if (! $changes) {
                return;
            }
            $row = $table->where($key);
            $previous = (clone $row)->lockForUpdate()->first();
            if (isset($changes['text_reminder'])) {
                $changed = ReminderChoices::setMuted($member->id, $marketId, ! $changes['text_reminder']);
                if ($changed || $previous->text_reminder !== (int) $changes['text_reminder']) {
                    $this->plus->recordEventTexts($phone, $marketId, 'going_reminder', $changes['text_reminder']);
                }
            }
            $values = $changes;
            if (isset($changes['email_reminder'])) {
                $values['email_reminder_hash'] = $changes['email_reminder'] ? $this->recipient($current) : null;
            }
            $row->update($values);
            Audit::create(['identity_id' => $current->id, 'action' => 'market.going.preferences',
                'details' => ['market_id' => $marketId, ...$changes]]);
        }, 3);
    }

    /** All day-before channels use the date and clock at the venue, including daylight saving changes. */
    public function due(Market $event): bool
    {
        if ($event->status !== 'published' || $event->superseded_by_market_id || ! $event->starts_at?->isFuture()
            || ! $event->ends_at?->gt($event->starts_at)) {
            return false;
        }
        $local = now($event->timezone);
        if ($local->hour < 10 || $local->hour >= 18 || ! $local->copy()->addDay()->isSameDay($event->starts_at->copy()->timezone($event->timezone))) {
            return false;
        }
        $this->notices->attach($event->newCollection([$event]));

        return ! $event->hasCancellationNotice;
    }

    public function emails(MarketplaceEventAlerts $alerts): void
    {
        if (! config('marketplace.enabled') || ! config('marketplace.market_reminders') || ! ReminderChannels::emailReady('day_before_email')) {
            return;
        }
        $plans = DB::table('marketplace_market_rsvps')->where('email_reminder', true)
            ->whereNotNull('email_reminder_hash')->where('going_at', '<=', now());
        $events = Market::where('status', 'published')->whereNull('superseded_by_market_id')
            ->whereBetween('starts_at', [now(), now()->addDays(3)])->whereIn('id', (clone $plans)->select('market_id'));
        foreach ($events->lazyById(100) as $market) {
            if (! $this->due($market)) {
                continue;
            }
            $key = 'going-email-'.$market->id.'-'.$market->starts_at->copy()->timezone($market->timezone)->toDateString();
            $targets = (clone $plans)->where('market_id', $market->id)
                ->whereNotExists(fn ($query) => $query->from('marketplace_alert_deliveries')
                    ->whereColumn('identity_id', 'marketplace_market_rsvps.identity_id')->where('delivery_key', $key));
            foreach ($targets->lazyById(100, 'identity_id') as $plan) {
                $fresh = Market::find($market->id);
                if (! $fresh || ! $this->due($fresh) || MarketChangeAlerts::version($fresh) !== MarketChangeAlerts::version($market)) {
                    break;
                }
                $member = Identity::where('active', true)->find($plan->identity_id);
                if (! $member || ! filter_var($member->email, FILTER_VALIDATE_EMAIL)
                    || ! (clone $targets)->where('identity_id', $member->id)->where('email_reminder_hash', $this->recipient($member))->exists()
                    || app(PaidMarketAttendance::class)->hasPickup($member->id, $market->id)) {
                    continue;
                }
                $when = $fresh->starts_at->copy()->timezone($fresh->timezone)->format('D, M j · g:i a T');
                $url = route('marketplace.public.markets.show', $fresh->slug);
                $unsubscribe = URL::signedRoute('marketplace.public.plus.unsubscribe', ['member' => $member->id, 'topic' => 'reminder']);
                $html = view('emails.marketplace-going-reminder', ['market' => $fresh, 'when' => $when, 'url' => $url, 'unsubscribe' => $unsubscribe])->render();
                $subject = 'Tomorrow · '.Str::limit(Str::squish($fresh->name), 100);
                $plain = $subject."\n".$when."\n".$fresh->address."\n".$url."\n\nUnsubscribe from event emails\n".$unsubscribe;
                $alerts->memberEmail($member->id, $key, $member->email, $subject, $plain, $html);
            }
        }
    }
}
