<?php

namespace App\Services\Marketplace;

use App\Models\Marketplace\Audit;
use App\Models\Marketplace\Identity;
use App\Models\Marketplace\Operation;
use App\Models\Marketplace\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

/** The buyer's choice is separate from attendance, receipts, and marketing. */
final class PickupReminders
{
    private const EMAIL = 'mm_pickup_email';

    private function key(int $member): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'mm-pickup-email:'.config('marketplace.host').':'.$member)->toString();
    }

    private function binding(int $member, string $email): string
    {
        return hash_hmac('sha256', $this->key($member).':'.strtolower(trim($email)), config('app.key'));
    }

    private function preference(int $member): ?Operation
    {
        return Operation::where('uuid', $this->key($member))->where('kind', self::EMAIL)
            ->where('subject_id', $member)->first();
    }

    public function settings(Identity $member): array
    {
        $row = $this->preference($member->id);
        $binding = $this->binding($member->id, $member->email);

        return [
            'enabled' => $row?->status === 'active' && hash_equals($binding, $row->payload['recipient'] ?? ''),
            'revision' => hash_hmac('sha256', $binding.':'.($row?->payload['revision'] ?? ''), config('app.key')),
        ];
    }

    public function save(Identity $member, string $revision, bool $enabled, bool $signup = false): void
    {
        DB::transaction(function () use ($member, $revision, $enabled, $signup) {
            $current = Identity::where('active', true)->lockForUpdate()->findOrFail($member->id);
            $settings = $this->settings($current);
            if (! hash_equals($settings['revision'], $revision)) {
                throw ValidationException::withMessages(['pickup_email' => 'Your email settings changed. Review them and try again.']);
            }
            if ($settings['enabled'] === $enabled) {
                return;
            }
            Operation::updateOrCreate(['uuid' => $this->key($current->id)], [
                'kind' => self::EMAIL, 'subject_id' => $current->id, 'status' => $enabled ? 'active' : 'off',
                'payload' => ['recipient' => $this->binding($current->id, $current->email),
                    'revision' => (string) Str::uuid(), 'changed' => now()->timestamp],
            ]);
            Audit::create(['identity_id' => $current->id, 'action' => 'pickup.email',
                'details' => ['enabled' => $enabled, 'source' => $signup ? '/account/set-password' : '/account/event-alerts']]);
        }, 3);
    }

    public function allows(Order $order, \DateTimeInterface $due): bool
    {
        if (! config('marketplace_alerts.pickup_reminders') || ! $order->identity_id) {
            return false;
        }
        $row = $this->preference($order->identity_id);

        return $row?->status === 'active' && ($row->payload['changed'] ?? PHP_INT_MAX) <= $due->getTimestamp()
            && hash_equals($this->binding($order->identity_id, (string) ($order->customer['email'] ?? '')), $row->payload['recipient'] ?? '');
    }
}
