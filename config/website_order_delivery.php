<?php

return [
    'sendgrid_tenant_ids' => array_values(array_filter(array_map(
        'intval', explode(',', (string) env('WEBSITE_ORDER_DELIVERY_SENDGRID_TENANT_IDS', ''))
    ), fn (int $id) => $id > 0)),
];
