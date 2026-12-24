<?php

return [
    // Without this, behind a proxy every visitor shares the proxy's address and links are made with http.
    'proxies' => env('TRUSTED_PROXIES'),
];
