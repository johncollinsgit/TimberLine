<?php

namespace App\Jobs;

use App\Models\EverbranchMobilePushDevice;
use App\Models\FieldServiceJobNotification;
use App\Models\TeamMessage;
use App\Models\Tenant;
use App\Services\Mobile\FieldWebPush;
use App\Support\Auth\CollinsField;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendFieldWebPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(public string $kind, public int $eventId, public ?int $deviceId = null) {}

    public function handle(FieldWebPush $push): void
    {
        $event = match ($this->kind) {
            'message' => TeamMessage::whereNull('deleted_at')->find($this->eventId),
            'alert' => FieldServiceJobNotification::where('channel', 'in_app')->whereNull('read_at')->find($this->eventId),
            default => null,
        };
        if (! $event || ! $push->publicKey() || ! ($tenant = Tenant::where('slug', CollinsField::SLUG)->find($event->tenant_id))) {
            return;
        }
        $devices = EverbranchMobilePushDevice::where('platform', FieldWebPush::PLATFORM)
            ->where('notifications_enabled', true)
            ->whereIn('user_id', $tenant->users()->wherePivot('membership_active', true)->select('users.id'))
            ->when($this->kind === 'alert', fn ($q) => $q->where('user_id', $event->user_id));
        if (! $this->deviceId) {
            foreach ($devices->pluck('id') as $id) {
                self::dispatch($this->kind, $this->eventId, (int) $id);
            }

            return;
        }
        if (($device = $devices->find($this->deviceId)) && $push->deliver($device, $tenant, $this->kind, $this->eventId) === 'retry') {
            throw new \RuntimeException('Field push temporarily unavailable.');
        }
    }
}
