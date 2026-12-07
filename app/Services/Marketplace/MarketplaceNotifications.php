<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\Market;
use App\Models\Marketplace\Membership;
use App\Models\Marketplace\Order;
use App\Models\Marketplace\OrderLine;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MarketplaceNotifications
{
    public function inbox(Identity $identity): Builder
    {
        return DB::table('marketplace_customer_notifications')
            ->where('identity_id', $identity->id)
            ->where(fn ($q) => $q->whereNull('maker_id')->orWhereIn('maker_id', Membership::select('maker_id')
                ->where('identity_id', $identity->id)->where('role', 'owner')->where('active', true)))
            ->where(fn ($q) => $q->whereNotIn('kind', ['pickup_ready', 'pickup_collected'])->orWhereIn('subject_id',
                Order::select('id')->where('email_hash', hash('sha256', $identity->email))));
    }

    public function followed(Identity $shopper, Maker $maker): void
    {
        $this->notifyOwners($maker, 'follow', $shopper->id.':'.$maker->id, 'A customer followed '.$maker->name.'.', $shopper->id);
    }

    public function topEight(Identity $shopper, Maker $maker, bool $shared): void
    {
        if ($shared) {
            $this->notifyOwners($maker, 'top_eight', $shopper->id.':'.$maker->id, 'A customer added '.$maker->name.' to a shared Top 8.', $shopper->id);
        }
    }

    public function makerInvited(Maker $maker, Market $market, int $auditId): void
    {
        $this->notifyOwners($maker, 'invitation', (string) $auditId, 'Your shop was invited to '.$market->name.'.');
    }

    public function pickupMilestone(OrderLine $line, string $action): void
    {
        $order = $line->order;
        if (! str_starts_with((string) $order->group_key, 'pickup:') || ! in_array($action, ['ready', 'collected'], true)) {
            return;
        }
        if ($line->fulfillment_status !== ($action === 'ready' ? 'ready' : 'fulfilled')) {
            return;
        }
        $email = strtolower(trim((string) ($order->customer['email'] ?? '')));
        if ($email === '' || ! hash_equals((string) $order->email_hash, hash('sha256', $email))) {
            return;
        }
        $recipient = Identity::where('active', true)->where('email', $email)->value('id');
        if ($recipient) {
            $description = $action === 'ready' ? ' is ready for pickup.' : ' was collected.';
            $this->record($recipient, 'pickup_'.$action, (string) $line->id, $order->id, null, $line->title.$description);
        }
    }

    private function notifyOwners(Maker $maker, string $kind, string $event, string $message, ?int $except = null): void
    {
        $owners = Membership::where('maker_id', $maker->id)->where('active', true)->where('role', 'owner')
            ->whereHas('identity', fn ($identity) => $identity->where('active', true))
            ->when($except, fn ($query) => $query->where('identity_id', '!=', $except))->distinct()->pluck('identity_id');
        foreach ($owners as $recipient) {
            $this->record($recipient, $kind, $event, $maker->id, $maker->id, $message);
        }
    }

    private function record(int $recipient, string $kind, string $event, int $subject, ?int $makerId, string $message): void
    {
        DB::table('marketplace_customer_notifications')->insertOrIgnore([
            'identity_id' => $recipient,
            'event_key' => hash('sha256', $kind.':'.$event),
            'kind' => $kind, 'subject_id' => $subject, 'maker_id' => $makerId,
            'message' => $message, 'created_at' => now(),
        ]);
    }
}
