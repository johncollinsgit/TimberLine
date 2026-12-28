<?php

namespace App\Services\Marketplace;

final class ReminderChannels
{
    public static function enabled(string $kind): bool
    {
        if (! config('marketplace.enabled') || config('marketplace_alerts.reminders_paused')) {
            return false;
        }

        $default = match ($kind) {
            'day_before_email', 'maker_digest' => 'email_enabled',
            'day_before_sms' => 'sms_enabled',
        };

        return (config('marketplace_alerts.'.$kind) ?? config('marketplace_alerts.'.$default)) === true;
    }

    public static function scheduled(): bool
    {
        return self::enabled('day_before_email') || self::enabled('day_before_sms') || self::enabled('maker_digest');
    }

    public static function emailReady(string $kind): bool
    {
        return self::enabled($kind) && filled(config('services.sendgrid.api_key'))
            && filter_var(config('marketplace_alerts.from'), FILTER_VALIDATE_EMAIL);
    }
}
