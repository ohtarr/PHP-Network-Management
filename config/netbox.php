<?php

return [
    'base_url'        => env('NETBOX_BASE_URL'),
    'api_token'       => env('NETBOX_API_TOKEN'),
    'webhook_secret'  => env('NETBOX_WEBHOOK_SECRET'),

    'http_connect_timeout' => (float) env('NETBOX_HTTP_CONNECT_TIMEOUT', 5),
    'http_timeout'         => (float) env('NETBOX_HTTP_TIMEOUT', 15),

    'discovery_queue' => env('NETBOX_DISCOVERY_QUEUE', 'netbox-discovery'),

    // Call manager IPs used by prefix/DHCP option handling.
    'callmanager1' => env('CALLMANAGER1'),
    'callmanager2' => env('CALLMANAGER2'),
];
