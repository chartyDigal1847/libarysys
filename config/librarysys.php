<?php

return [
    'service_name' => env('LIBRARYSYS_SERVICE_NAME', 'LibrarySys'),
    'service_key' => env('LIBRARYSYS_SERVICE_KEY', 'librarysys-service'),
    'service_url' => env('LIBRARYSYS_SERVICE_URL', env('APP_URL')),
    'api_version' => env('LIBRARYSYS_API_VERSION', 'v1'),
    'trusted_portal_url' => env('PORTAL_URL', env('APP_PORTAL_URL', 'https://deoris.test')),
    'event_secret' => env('LIBRARYSYS_EVENT_SECRET'),
    'redis_channels' => [
        'events' => env('LIBRARYSYS_REDIS_CHANNEL_EVENTS', 'library.events'),
        'notifications' => env('LIBRARYSYS_REDIS_CHANNEL_NOTIFICATIONS', 'library.notifications'),
    ],
    'queue_names' => [
        'library' => env('LIBRARYSYS_QUEUE_LIBRARY', 'library'),
        'notifications' => env('LIBRARYSYS_QUEUE_NOTIFICATIONS', 'notifications'),
        'inventory' => env('LIBRARYSYS_QUEUE_INVENTORY', 'inventory'),
        'events' => env('LIBRARYSYS_QUEUE_EVENTS', 'events'),
    ],
];
