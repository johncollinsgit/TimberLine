<?php

namespace App\Services\Marketplace;

use App\Mail\MarketplaceMakerInvitation;
use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Maker;
use App\Models\Marketplace\MarketOrganizer;
use App\Models\Marketplace\Operation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** A one-time inbox notice is independent of following, RSVP, email and SMS preferences. */
final class DirectoryConnections
{
    private const ALERT = 'tr_directory_alert';

    private const INVITE = 'tr_directory_invitation';

    public function target(int $id, bool $lock = false): ?Maker
    {
        if (! $id) {
            return null;
        }

        return Maker::whereIn('status', ['unclaimed', 'pending', 'approved'])
            ->whereIn('id', app(TravelersRest::class)->entries()->select('subject_id'))
            ->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function joined(?Maker $business): bool
    {
        if ($business) {
            return $business->status === 'approved';
        }

        return MarketOrganizer::whereIn('market_id', app(TravelersRest::class)->dates()->where('ends_at', '>', now())->select('id'))
            ->where('status', 'approved')->whereHas('identity', fn ($q) => $q->where('active', true))->exists();
    }

    private function key(int $target, int $identity): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "marketsandmakers.com/Tr/notify/$target/$identity")->toString();
    }

    public function watching(int $target, ?Identity $member): bool
    {
        return $member && Operation::where('kind', self::ALERT)->where('uuid', $this->key($target, $member->id))->where('status', 'waiting')->exists();
    }

    public function watch(Identity $member, int $target, bool $on): void
    {
        DB::transaction(function () use ($member, $target, $on) {
            $business = $this->target($target, true);
            Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            abort_if($on && $this->joined($business), 409, 'This profile is already live.');
            $op = Operation::firstOrNew(['kind' => self::ALERT, 'uuid' => $this->key($target, $member->id)]);
            if (! $on && ! $op->exists) {
                return;
            }
            $op->fill(['subject_id' => $target, 'status' => $on ? 'waiting' : 'stopped', 'payload' => ['identity' => $member->id]])->save();
        }, 3);
    }

    public function announce(int $target, int $subject): void
    {
        if ($target && ! app(TravelersRest::class)->entries()->where('subject_id', $target)->exists()) {
            return;
        }
        $subscriptions = Operation::where('kind', self::ALERT)->where('subject_id', $target)->where('status', 'waiting')->lockForUpdate()->get();
        if ($subscriptions->isEmpty()) {
            return;
        }
        $business = $this->target($target);
        if (! $this->joined($business)) {
            return;
        }
        $message = $business ? $business->name.' joined Markets & Makers. Visit their maker page.' : 'Travelers Rest Farmers Market has a verified organizer. See upcoming dates.';
        $recipients = Identity::where('active', true)->whereIn('id', $subscriptions->map(fn ($row) => $row->payload['identity']))->get()->keyBy('id');
        $skip = $business ? $business->memberships()->where('active', true)->pluck('identity_id')
            : DB::table('marketplace_customer_notifications')->where('kind', 'organizer_joined')->where('subject_id', $subject)->pluck('identity_id');
        foreach ($subscriptions as $op) {
            $member = $recipients->get($op->payload['identity']);
            if ($member && ! $skip->contains($member->id)) {
                app(MarketplaceNotifications::class)->directoryAlert($member, $target, $subject, Str::limit($message, 245));
            }
            $op->update(['status' => 'completed']);
        }
    }

    private function recipientKey(string $email): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-directory-invite/'.hash_hmac('sha256', strtolower(trim($email)), config('app.key')))->toString();
    }

    public function canInvite(?Maker $maker): bool
    {
        if (! $maker || $maker->status !== 'unclaimed' || $maker->tenant_id || $maker->connected_by || $maker->memberships()->exists()) {
            return false;
        }
        $email = $maker->private_details['directory_invitation_email'] ?? null;
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        if (Operation::where(['kind' => TravelersRest::CLAIM, 'subject_id' => $maker->id, 'status' => 'requested'])->exists()) {
            return false;
        }

        return ! Operation::where('kind', self::INVITE)
            ->where(fn ($q) => $q->where('subject_id', $maker->id)->orWhere('uuid', $this->recipientKey($email)))->exists();
    }

    public function invite(int $id, Identity $sender): void
    {
        // Reserve before contacting the mailer. Neither a repeated click nor ambiguous delivery retries a send.
        $send = DB::transaction(function () use ($id, $sender) {
            $maker = $this->target($id, true);
            Identity::where('active', true)->lockForUpdate()->findOrFail($sender->id);
            if (! $this->canInvite($maker)) {
                return null;
            }
            abort_if(Audit::where('identity_id', $sender->id)->where('action', 'tr.invite_requested')
                ->where('created_at', '>', now()->subDay())->count() >= 3, 429);
            $address = $maker->private_details['directory_invitation_email'];
            $row = Operation::firstOrCreate(['kind' => self::INVITE, 'uuid' => $this->recipientKey($address)],
                ['subject_id' => $id, 'status' => 'reserved', 'payload' => ['sender' => $sender->id]]);
            if (! $row->wasRecentlyCreated) {
                return null;
            }
            Audit::create(['action' => 'tr.invite_requested', 'identity_id' => $sender->id, 'subject_id' => $id]);

            return [$address, $maker->name, $row];
        }, 3);
        if (! $send) {
            throw ValidationException::withMessages(['invite' => 'Email invitation unavailable. You can share the claim link.']);
        }
        [$address,$name,$op] = $send;
        try {
            $delivered = Mail::to($address)->send(new MarketplaceMakerInvitation($name, route('marketplace.public.tr.claim', $id)));
        } catch (\Throwable) {
            $delivered = false;
        }
        $op->update(['status' => $delivered ? 'submitted' : 'needs_review']);
        if (! $delivered) {
            throw ValidationException::withMessages(['invite' => 'We could not confirm email delivery. Share the claim link instead.']);
        }
    }
}
