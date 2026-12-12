<?php

namespace App\Services\Marketplace;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class MarketplaceAlertTransport
{
    public function email(string $email, string $subject, string $plain, string $html, string $ref): Response
    {
        return Http::withToken(config('services.sendgrid.api_key'))->timeout(12)->post('https://api.sendgrid.com/v3/mail/send', [
            'from' => ['email' => config('marketplace_alerts.from'), 'name' => 'Markets & Makers'],
            'reply_to' => ['email' => config('marketplace_alerts.reply_to')], 'subject' => $subject,
            'personalizations' => [['to' => [['email' => $email]], 'custom_args' => ['mm_plus_delivery' => $ref]]],
            'content' => [['type' => 'text/plain', 'value' => $plain], ['type' => 'text/html', 'value' => $html]],
        ]);
    }

    public function sms(string $phone, string $body, string $ref): Response
    {
        $sid = config('marketing.twilio.account_sid');

        return Http::asForm()->withBasicAuth($sid, config('marketing.twilio.auth_token'))->timeout(12)
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json', [
                'To' => $phone, 'From' => config('marketplace.support_phone'),
                'MessagingServiceSid' => config('marketplace_alerts.messaging_service'), 'Body' => $body,
                'StatusCallback' => route('marketplace.public.phone.alert-status', $ref),
            ]);
    }
}
