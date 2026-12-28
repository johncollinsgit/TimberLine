<?php

return [
    'owner_id' => (int) env('MARKETPLACE_WATCH_OWNER_ID', 0),
    'member_id' => (int) env('MARKETPLACE_WATCH_MEMBER_ID', 0),
    'measure' => (bool) env('MARKETPLACE_WATCH_MEASURE', false),
    'phone_sha256' => env('MARKETPLACE_WATCH_PHONE_SHA256', ''),
    'urgent' => (bool) env('MARKETPLACE_WATCH_URGENT', false),
    'alerts_since' => env('MARKETPLACE_WATCH_ALERTS_SINCE'),
    'daily' => (bool) env('MARKETPLACE_WATCH_DAILY', false),
    'ai' => (bool) env('MARKETPLACE_WATCH_AI', false),
    'limit' => (int) env('MARKETPLACE_WATCH_DAILY_LIMIT', 12),
];
