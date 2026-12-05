<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_unique(array_filter(array_merge(
        [env('FRONTEND_URL')],
        env('APP_ENV', 'production') === 'local'
            ? ['http://localhost:5173', 'http://127.0.0.1:5173', 'http://localhost:3000']
            : []
    )))),

    'allowed_origins_patterns' => [
        '#^https://([a-z0-9-]+\.)*modmr\.gov\.bd$#i',
    ],

    'allowed_headers' => [
        'Accept',
        'Authorization',
        'Content-Type',
        'Origin',
        'X-Correlation-ID',
        'X-Requested-With',
        'X-CSRF-TOKEN',
    ],

    'exposed_headers' => [
        'Authorization',
        'X-Total-Count',
        'X-Administrative-Scope',
    ],

    'max_age' => 86400,

    'supports_credentials' => true,

];
