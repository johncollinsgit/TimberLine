<?php

namespace App\Console\Commands;

use App\Mail\WatershedMail;
use App\Models\Tenant;
use App\Services\Community\CommunitySignupOutbox;
use App\Services\Soccer\WrenSignupSms;
use App\Services\Watershed\WatershedStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class WatershedProcess extends Command
{
    protected $signature = 'watershed:process';

    protected $description = 'Deliver Watershed registration email, SMS and web push notifications';

    public function handle(): int
    {
        if (! config('watershed.enabled')) {
            return self::SUCCESS;
        }
        $tenant = Tenant::where('slug', config('watershed.tenant_slug'))->firstOrFail();
        $s = app(WatershedStore::class);
        $sms = app(WrenSignupSms::class);
        $due = $s->query('deliveries', $tenant->id)->where('delivery_key', 'not like', CommunitySignupOutbox::PREFIX.'%')
            ->where(fn ($q) => $q->where('status', 'pending')
                ->orWhere(fn ($retry) => $retry->where('status', 'retry')->where('updated_at', '<=', now()->subMinutes(5))))
            ->when(! $sms->withinSendingHours(), fn ($q) => $q->where('delivery_key', 'not like', 'signup:%'))
            ->orderBy('created_at')->limit(50)->get();
        foreach ($due as $item) {
            $p = $s->decrypt($item->payload);
            $signup = ($p['channel'] ?? null) === 'roster_sms';
            if ($signup && ! $sms->withinSendingHours()) {
                continue;
            }
            $claimed = $s->query('deliveries', $tenant->id)->where('id', $item->id)
                ->where('status', $item->status)->where('updated_at', $item->updated_at)
                ->update(['status' => 'sending', 'updated_at' => now()]);
            if (! $claimed) {
                continue;
            }
            if ($signup) {
                $this->sendSignupText($sms, $s, $tenant->id, $item, $p);

                continue;
            }
            if (($p['leader'] ?? false) && ! in_array($p['email'], config('watershed.leaders'), true)) {
                $s->query('deliveries', $tenant->id)->where('id', $item->id)->update(['status' => 'suppressed']);

                continue;
            }
            try {
                $link = ($p['leader'] ?? false)
                    ? 'https://app.theeverbranch.com/watershed?tenant='.$tenant->slug
                    : config('watershed.origin').'/register';
                $sent = Mail::to($p['email'])->send(new WatershedMail(
                    $p['title'],
                    $p['body'],
                    link: $link,
                    includePlacementNotice: $p['placement_notice'] ?? false,
                ));
                $s->query('deliveries', $tenant->id)->where('id', $item->id)->update(['status' => 'accepted', 'provider_message_id' => $sent?->getMessageId(), 'updated_at' => now()]);
            } catch (\Throwable $e) {
                $s->query('deliveries', $tenant->id)->where('id', $item->id)->update(['status' => 'uncertain', 'updated_at' => now()]);
            }
        }

        app(CommunitySignupOutbox::class)->run($s, $tenant->id, 'watershed');

        return self::SUCCESS;
    }

    private function sendSignupText(WrenSignupSms $sms, WatershedStore $store, int $tenant, object $item, array $payload): void
    {
        $attempt = ($payload['attempts'] ?? 0) + 1;
        try {
            $result = $sms->deliver($tenant, $payload, 'watershed:'.$item->delivery_key.':'.$attempt);
        } catch (\Throwable) {
            $result = ['status' => 'uncertain', 'provider_message_id' => null, 'error' => 'provider_unavailable'];
        }
        $status = $result['status'];
        $store->query('deliveries', $tenant)->where('id', $item->id)->where('status', 'sending')->update([
            'status' => $status === 'failed' && $attempt < 5 ? 'retry' : $status,
            'provider_message_id' => $result['provider_message_id'],
            'payload' => $store->encrypt([...$payload, 'attempts' => $attempt, 'error' => $result['error']]),
            'updated_at' => now(),
        ]);
    }
}
