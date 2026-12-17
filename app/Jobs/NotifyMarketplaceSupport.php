<?php

namespace App\Jobs;

use App\Models\Marketplace\Operation;
use App\Models\Marketplace\SupportMessage;
use App\Services\Marketplace\MarketplaceAccess;
use App\Services\Marketplace\MarketplaceSupportSms;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class NotifyMarketplaceSupport implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $noticeId) {}

    public function handle(): void
    {
        $notice = Operation::where('kind', 'mm_support_alert')->findOrFail($this->noticeId);
        if ($notice->status !== 'pending') {
            return;
        }
        $sender = app(MarketplaceSupportSms::class)->sender();
        $tenant = app(MarketplaceAccess::class)->store()?->tenant_id;
        if (! $sender || ! $tenant || $notice->created_at->lt(now()->subHour())
            || ! SupportMessage::forTenantId($tenant)->whereNull('read_at')->whereKey($notice->subject_id)->exists()) {
            Operation::whereKey($notice->id)->where('status', 'pending')->update(['status' => 'paused']);

            return;
        }
        ['account' => $sid, 'token' => $token, 'from' => $from, 'to' => $to] = $sender;
        if (! Operation::whereKey($notice->id)->where('status', 'pending')->update(['status' => 'sending'])) {
            return;
        }
        try {
            $response = Http::withoutRedirecting()->asForm()->withBasicAuth($sid, $token)->connectTimeout(4)->timeout(10)
                ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json', ['To' => $to, 'From' => $from, 'MessagingServiceSid' => $sender['service'],
                    'Body' => 'Markets & Makers support request MM-'.$notice->subject_id.'. Open the marketplace support inbox for details. Reply STOP to unsubscribe.']);
            $provider = $response->json('sid');
            $accepted = $response->successful() && is_string($provider) && preg_match('/^SM[0-9a-f]{32}$/iD', $provider);
            $notice->update(['status' => $accepted ? 'accepted' : ($response->status() === 429 ? 'pending' : 'review'),
                'result' => ['provider_id' => $accepted ? $provider : null, 'http' => $response->status(), 'error_code' => $response->json('code')]]);
        } catch (ConnectionException) {
            // A lost response may follow an accepted SMS. Keep the ticket and avoid a duplicate text.
            $notice->update(['status' => 'review']);
        }
    }
}
