<?php

namespace App\Jobs;

use App\Models\Marketplace\Operation;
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
        $sid = config('marketing.twilio.account_sid');
        $token = config('marketing.twilio.auth_token');
        $to = config('marketplace.support_alert_to');
        $from = config('marketplace.support_phone');
        if (! $sid || ! $token || ! $from || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', (string) $to)) {
            return;
        }
        if (! Operation::whereKey($notice->id)->where('status', 'pending')->update(['status' => 'sending'])) {
            return;
        }
        try {
            $response = Http::withoutRedirecting()->asForm()->withBasicAuth($sid, $token)->connectTimeout(4)->timeout(10)
                ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json', ['To' => $to, 'From' => $from,
                    'Body' => 'Markets & Makers support request MM-'.$notice->subject_id.'. Open the marketplace support inbox for details.']);
            $provider = $response->json('sid');
            $accepted = $response->successful() && is_string($provider) && preg_match('/^SM[0-9a-f]{32}$/iD', $provider);
            $notice->update(['status' => $accepted ? 'accepted' : ($response->status() === 429 ? 'pending' : 'review'),
                'result' => ['provider_id' => $accepted ? $provider : null, 'http' => $response->status()]]);
        } catch (ConnectionException) {
            // A lost response may follow an accepted SMS. Keep the ticket and avoid a duplicate text.
            $notice->update(['status' => 'review']);
        }
    }
}
