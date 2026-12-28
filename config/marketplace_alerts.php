<?php

return [
    'email_enabled' => (bool) env('MARKETPLACE_EVENT_EMAIL_ENABLED', false),
    'sms_enabled' => (bool) env('MARKETPLACE_EVENT_SMS_ENABLED', false),
    // A missing narrow switch preserves the existing channel policy. Explicit settings are independent.
    'day_before_email' => env('MARKETPLACE_DAY_BEFORE_EMAIL_ENABLED'),
    'day_before_sms' => env('MARKETPLACE_DAY_BEFORE_SMS_ENABLED'),
    'maker_digest' => env('MARKETPLACE_MAKER_DIGEST_ENABLED'),
    'reminders_paused' => env('MARKETPLACE_REMINDERS_PAUSED', false) !== false,
    // Test destinations are supplied to the pilot command process only.
    'pilot_email_sha256' => null,
    'pilot_phone_sha256' => null,
    'pilot_phone' => null,
    // Optional dedicated account for this number, including its signed inbound callbacks.
    'account' => env('MARKETPLACE_PHONE_ACCOUNT_SID'),
    'token' => env('MARKETPLACE_PHONE_AUTH_TOKEN'),
    'messaging_service' => env('MARKETPLACE_EVENT_MESSAGING_SERVICE_SID'),
    'from' => env('MARKETPLACE_EVENT_EMAIL_FROM', 'events@marketsandmakers.com'),
    'reply_to' => 'signin@marketsandmakers.com',
];
