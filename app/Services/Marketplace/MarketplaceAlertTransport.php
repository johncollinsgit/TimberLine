<?php

namespace App\Services\Marketplace;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class MarketplaceAlertTransport
{
    public function email(string $email, string $subject, string $plain, string $html, string $ref): Response
    {
        $brand = MarketplaceMailBrand::name();
        if (! str_starts_with(ltrim($plain), $brand)) {
            $plain = $brand."\n\n".$plain;
        }

        return Http::withToken(config('services.sendgrid.api_key'))->timeout(12)->post('https://api.sendgrid.com/v3/mail/send', [
            'from' => ['email' => config('marketplace_alerts.from'), 'name' => MarketplaceMailBrand::name()],
            'reply_to' => ['email' => config('marketplace_alerts.reply_to')], 'subject' => $subject,
            'personalizations' => [['to' => [['email' => $email]], 'custom_args' => ['mm_plus_delivery' => $ref]]],
            'content' => [['type' => 'text/plain', 'value' => $plain], ['type' => 'text/html', 'value' => $html]],
        ]);
    }

    public function credentials(): array
    {
        $account = config('marketplace_alerts.account');
        $token = config('marketplace_alerts.token');
        if (! $account && ! $token) {
            $account = config('marketing.twilio.account_sid');
            $token = config('marketing.twilio.auth_token');
        }

        return [(string) $account, (string) $token];
    }

    public function smsReady(bool $pickup = false): bool
    {
        [$account, $token] = $this->credentials();

        return config('marketplace.enabled') && (config('marketplace_alerts.sms_enabled')
            || ($pickup && config('marketplace_alerts.pickup_reminders')))
            && preg_match('/^AC[0-9a-f]{32}$/iD', $account) && filled($token)
            && preg_match('/^MG[0-9a-f]{32}$/iD', (string) config('marketplace_alerts.messaging_service'))
            && preg_match('/^\+[1-9]\d{7,14}$/D', (string) config('marketplace.support_phone'));
    }

    public function sms(string $phone, string $body, string $ref, bool $pickup = false): Response
    {
        if (! $this->smsReady($pickup)) {
            throw new \LogicException('Marketplace text alerts are paused.');
        }
        [$sid, $token] = $this->credentials();

        return Http::withoutRedirecting()->asForm()->withBasicAuth($sid, $token)->connectTimeout(4)->timeout(12)
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json', [
                'To' => $phone, 'From' => config('marketplace.support_phone'),
                'MessagingServiceSid' => config('marketplace_alerts.messaging_service'), 'Body' => $body,
                'StatusCallback' => route('marketplace.public.phone.alert-status', $ref),
            ]);
    }
}
