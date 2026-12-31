<?php

return [
    'enabled' => env('CLICKPESA_ENABLED', false),
    'client_id' => env('CLICKPESA_CLIENT_ID'),
    'api_key' => env('CLICKPESA_API_KEY'),
    'webhook_secret' => env('CLICKPESA_WEBHOOK_SECRET'),
    'checksum_key' => env('CLICKPESA_CHECKSUM_KEY'),
];
