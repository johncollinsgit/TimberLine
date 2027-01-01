<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class ActivityEmails
{
    private const KIND = 'mm_activity_email';

    private const KINDS = ['maker_page_approved', 'community_review', 'maker_chat', 'shopper_chat'];

    private function key(Identity $member): array
    {
        return ['kind' => self::KIND, 'subject_id' => $member->id,
            'uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'marketsandmakers.com/activity-email/'.$member->id)->toString()];
    }

    public function enabled(Identity $member): bool
    {
        $choice = Operation::where($this->key($member))->where('status', 'active')->first();

        return $choice && $this->matches($choice, $member);
    }

    private function matches(Operation $choice, Identity $member): bool
    {
        return $member->active && filter_var($member->email, FILTER_VALIDATE_EMAIL)
            && ($choice->payload['address'] ?? null) === ReminderChoices::fingerprint($member->email);
    }

    public function set(Identity $member, bool $enabled): void
    {
        DB::transaction(function () use ($member, $enabled) {
            $current = Identity::whereKey($member->id)->where('active', true)->lockForUpdate()->firstOrFail();
            $key = $this->key($current);
            if (! $enabled) {
                Operation::where($key)->delete();

                return;
            }
            abort_unless(app(MakerPlus::class)->eventEmailReady() && $current->email === $member->email
                && filter_var($current->email, FILTER_VALIDATE_EMAIL), 409);
            if (! $this->enabled($current)) {
                Operation::updateOrCreate($key, ['status' => 'active', 'payload' => [
                    'address' => ReminderChoices::fingerprint($current->email), 'since' => now()->timestamp,
                ]]);
            }
        });
    }

    /** One summary per sweep. Recheck membership, mutes and read status at delivery. */
    public function run(MarketplaceEventAlerts $alerts): void
    {
        if (! config('marketplace.enabled') || ! app(MakerPlus::class)->eventEmailReady() || config('marketplace_alerts.reminders_paused')) {
            return;
        }
        $recent = DB::table('marketplace_customer_notifications')->select('identity_id')->whereNull('read_at')
            ->whereIn('kind', self::KINDS)->where('created_at', '>', now()->subHour());
        Operation::where('kind', self::KIND)->where('status', 'active')->whereIn('subject_id', $recent)
            ->eachById(function (Operation $choice) use ($alerts) {
                $member = Identity::find($choice->subject_id);
                if (! $member || ! $this->matches($choice, $member) || ! isset($choice->payload['since'])) {
                    return;
                }
                $last = DB::table('marketplace_alert_deliveries')->where('identity_id', $member->id)
                    ->where('delivery_key', 'like', 'activity:%')->max('created_at');
                $items = app(MarketplaceNotifications::class)->alerts($member)->whereNull('read_at')
                    ->where('created_at', '>', now()->setTimestamp($choice->payload['since']))
                    ->where('created_at', '>', now()->subHour())
                    ->when($last, fn ($q) => $q->where('created_at', '>', $last))
                    ->whereIn('kind', self::KINDS)
                    ->where(fn ($q) => $q->whereNotIn('kind', ['maker_chat', 'shopper_chat'])->orWhereNotNull('chat_message_id'))
                    ->orderByDesc('created_at')->orderBy('event_key')->get(['kind', 'event_key']);
                if ($items->isEmpty()) {
                    return;
                }
                $lines = $items->map(fn ($item) => match ($item->kind) {
                    'maker_page_approved' => 'Your maker page is live.',
                    'community_review' => 'Your community post has a review update.',
                    default => 'You have a new private message.',
                })->unique()->values();
                $url = 'https://'.config('marketplace.host').route('marketplace.public.account.notifications', [], false);
                $preferences = 'https://'.config('marketplace.host').route('marketplace.public.account.notifications.preferences', [], false);
                $subject = $lines->count() === 1 ? $lines->first() : 'New activity on '.MarketplaceMailBrand::name();
                $html = view('emails.marketplace-activity', compact('lines', 'url', 'preferences'))->render();
                $alerts->memberEmail($member->id, 'activity:'.$items->first()->event_key, $member->email, $subject,
                    $lines->implode("\n")."\n".$url."\nManage emails: ".$preferences, $html);
            }, 50);
    }
}
