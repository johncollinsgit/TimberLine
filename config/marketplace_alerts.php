<?php

return [
    'email_enabled' => (bool) env('MARKETPLACE_EVENT_EMAIL_ENABLED', false),
    'pickup_reminders' => env('MARKETPLACE_PICKUP_REMINDERS', false) === true,
    'sms_enabled' => (bool) env('MARKETPLACE_EVENT_SMS_ENABLED', false),
    // Optional dedicated account for this number, including its signed inbound callbacks.
    'account' => env('MARKETPLACE_PHONE_ACCOUNT_SID'),
    'token' => env('MARKETPLACE_PHONE_AUTH_TOKEN'),
    'messaging_service' => env('MARKETPLACE_EVENT_MESSAGING_SERVICE_SID'),
    'from' => env('MARKETPLACE_EVENT_EMAIL_FROM', 'events@marketsandmakers.com'),
    'reply_to' => 'signin@marketsandmakers.com',
];
