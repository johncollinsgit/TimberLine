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

        return Http::withoutRedirecting()->withToken(config('services.sendgrid.api_key'))->timeout(12)->post('https://api.sendgrid.com/v3/mail/send', [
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

    public function smsReady(): bool
    {
        return config('marketplace_alerts.sms_enabled') && $this->smsConfigured();
    }

    public function reminderSmsReady(): bool
    {
        return ReminderChannels::enabled('day_before_sms') && $this->smsConfigured();
    }

    public function smsConfigured(): bool
    {
        [$account, $token] = $this->credentials();

        return config('marketplace.enabled')
            && preg_match('/^AC[0-9a-f]{32}$/iD', $account) && filled($token)
            && preg_match('/^MG[0-9a-f]{32}$/iD', (string) config('marketplace_alerts.messaging_service'))
            && preg_match('/^\+[1-9]\d{7,14}$/D', (string) config('marketplace.support_phone'));
    }

    public function sms(string $phone, string $body, string $ref): Response
    {
        if (! $this->smsReady()) {
            throw new \LogicException('Marketplace text alerts are paused.');
        }

        return $this->sendSms($phone, $body, $ref);
    }

    public function reminderSms(string $phone, string $body, string $ref): Response
    {
        if (! $this->reminderSmsReady()) {
            throw new \LogicException('Day-before texts are paused.');
        }

        return $this->sendSms($phone, $body, $ref);
    }

    public function ownerSms(string $phone, string $body, string $ref): Response
    {
        if (! $this->smsConfigured() || config('marketplace_watch.urgent') !== true
            || $phone !== config('marketplace.support_alert_to') || app(MarketplaceSupportSms::class)->staffStopped($phone)
            || ! hash_equals((string) config('marketplace_watch.phone_sha256'), hash('sha256', $phone))) {
            throw new \LogicException('Owner text alerts are paused or the destination differs.');
        }

        return $this->sendSms($phone, $body, $ref);
    }

    public function pilotSms(int $member, string $phone, string $body, string $ref): Response
    {
        ReminderPilot::verify($member, 'sms', $phone);

        return $this->sendSms($phone, $body, $ref);
    }

    public function pilotEmail(int $member, string $email, string $subject, string $plain, string $html, string $ref): Response
    {
        ReminderPilot::verify($member, 'email', $email);

        return $this->email($email, $subject, $plain, $html, $ref);
    }

    private function sendSms(string $phone, string $body, string $ref): Response
    {
        if (! preg_match('/^\+[1-9]\d{7,14}$/D', $phone) || $phone === config('marketplace.support_phone')) {
            throw new \LogicException('Invalid text destination.');
        }
        [$sid, $token] = $this->credentials();

        return Http::withoutRedirecting()->asForm()->withBasicAuth($sid, $token)->connectTimeout(4)->timeout(12)
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json', [
                'To' => $phone, 'From' => config('marketplace.support_phone'),
                'MessagingServiceSid' => config('marketplace_alerts.messaging_service'), 'Body' => $body,
                'StatusCallback' => 'https://'.config('marketplace.host').route('marketplace.public.phone.alert-status', $ref, false),
            ]);
    }
}
