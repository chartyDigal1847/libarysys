<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    | LibrarySys exposes REST APIs consumed by the DEORIS portal and ClearCheck.
    | Only trusted origins are allowed.
    */

    'paths' => ['api/*', 'library-sys/api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS'],

    'allowed_origins' => [
        env('PORTAL_URL', 'https://deoris.test'),
        env('APP_URL', 'http://localhost'),
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Content-Type',
        'X-Requested-With',
        'X-CSRF-TOKEN',
        'X-Portal-User-Id',
        'X-Portal-User-Name',
        'X-Portal-User-Email',
        'X-Portal-User-Role',
        'X-Forwarded-By',
        'X-Event-Source',
        'X-Event-Signature',
        'X-Event-Nonce',
        'Authorization',
    ],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
