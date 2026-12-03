<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'keycloak' => [
        'base_url' => env('KEYCLOAK_BASE_URL', 'http://localhost:8080'),
        'realm' => env('KEYCLOAK_REALM', 'idms-gov-realm'),
        'client_id' => env('KEYCLOAK_CLIENT_ID', 'idms-backend-api'),
        'public_key' => env('KEYCLOAK_PUBLIC_KEY'),
        'jwks_url' => env('KEYCLOAK_JWKS_URL', 'http://localhost:8080/realms/idms-gov-realm/protocol/openid-connect/certs'),
        'issuer' => env('KEYCLOAK_TOKEN_ISSUER', 'http://localhost:8080/realms/idms-gov-realm'),
        'audience' => env('KEYCLOAK_TOKEN_AUDIENCE', 'idms-backend-api'),
        'cache_ttl' => env('KEYCLOAK_JWKS_CACHE_TTL', 86400),
        'dev_auth_enabled' => (bool) env('KEYCLOAK_DEV_AUTH_ENABLED', false),
        'admin_driver' => env('KEYCLOAK_ADMIN_DRIVER', 'mock'), // 'mock' (dev/test) | 'keycloak' (Admin REST API)
        'admin_client_id' => env('KEYCLOAK_ADMIN_CLIENT_ID'),
        'admin_client_secret' => env('KEYCLOAK_ADMIN_CLIENT_SECRET'),
        'admin_timeout_seconds' => (int) env('KEYCLOAK_ADMIN_TIMEOUT_SECONDS', 5),
    ],

    'nid' => [
        'driver' => env('NID_VERIFICATION_DRIVER', 'mock'), // 'mock' (dev/test only) | 'government'
        'base_url' => env('NID_API_BASE_URL'),
        'verify_path' => env('NID_API_VERIFY_PATH'),
        'api_key' => env('NID_API_KEY'),
        'ssl_cert_path' => env('NID_API_SSL_CERT_PATH'),
        'ssl_key_path' => env('NID_API_SSL_KEY_PATH'),
        'timeout_seconds' => (int) env('NID_API_TIMEOUT_SECONDS', 5),
        'max_retries' => (int) env('NID_API_MAX_RETRIES', 2),
        'retry_delay_ms' => (int) env('NID_API_RETRY_DELAY_MS', 250),
        'rate_limit_per_minute' => (int) env('NID_RATE_LIMIT_PER_MINUTE', 30),
        'async_by_default' => (bool) env('NID_VERIFICATION_ASYNC', false),
    ],

    'sms' => [
        'driver' => env('SMS_GATEWAY_DRIVER', 'mock'), // 'mock' (dev/test) | 'teletalk'
        'base_url' => env('SMS_API_BASE_URL'),
        'api_key' => env('SMS_API_KEY'),
        'username' => env('SMS_API_USERNAME'),
        'sender_id' => env('SMS_SENDER_ID', 'MoDMR-IDMS'),
        'timeout_seconds' => (int) env('SMS_API_TIMEOUT_SECONDS', 5),
    ],

    'push' => [
        'driver' => env('PUSH_NOTIFICATION_DRIVER', 'mock'), // 'mock' (dev/test) | 'fcm'
        'fcm_endpoint' => env('FCM_API_ENDPOINT', 'https://fcm.googleapis.com/fcm/send'),
        'fcm_server_key' => env('FCM_SERVER_KEY'),
        'timeout_seconds' => (int) env('PUSH_API_TIMEOUT_SECONDS', 5),
    ],

    'document' => [
        'storage_driver' => env('DOCUMENT_STORAGE_DRIVER', 'laravel_private'), // 'laravel_private' | 'gov_object_store'
        'storage_disk' => env('DOCUMENT_STORAGE_DISK', 'documents_private'),
        'max_file_size_kb' => (int) env('DOCUMENT_MAX_FILE_SIZE_KB', 20480),
        'signed_url_ttl_minutes' => (int) env('DOCUMENT_SIGNED_URL_TTL_MINUTES', 15),
        'virus_scanner_driver' => env('DOCUMENT_VIRUS_SCANNER_DRIVER', 'mock'), // 'mock' (dev/test) | 'clamav'
        'clamav_host' => env('CLAMAV_HOST', '127.0.0.1'),
        'clamav_port' => (int) env('CLAMAV_PORT', 3310),
        'clamav_socket' => env('CLAMAV_SOCKET'),
        'clamav_timeout_seconds' => (int) env('CLAMAV_TIMEOUT_SECONDS', 5),
    ],

    'geoserver' => [
        'url' => env('GEOSERVER_URL', 'http://localhost:8090/geoserver'),
        'workspace' => env('GEOSERVER_WORKSPACE', 'idms'),
        'datastore' => env('GEOSERVER_DATASTORE', 'idms_postgis'),
        'username' => env('GEOSERVER_ADMIN_USER'),
        'password' => env('GEOSERVER_ADMIN_PASSWORD'),
    ],

    'ai' => [
        'enabled' => (bool) env('AI_FEATURES_ENABLED', true),
        'provider' => env('AI_PROVIDER_DRIVER', 'sovereign_local'), // 'sovereign_local' | 'gov_llm_gateway' | 'external_approved'
        'model_name' => env('AI_MODEL_NAME', 'idms-sovereign-advisory-v2'),
        'model_version' => env('AI_MODEL_VERSION', '2.0.0'),
        'gov_gateway_url' => env('AI_GOV_GATEWAY_URL'),
        'gov_gateway_token' => env('AI_GOV_GATEWAY_TOKEN'),
        'external_endpoint' => env('AI_EXTERNAL_ENDPOINT'),
        'external_api_key' => env('AI_EXTERNAL_API_KEY'),
        'external_authorized' => (bool) env('AI_EXTERNAL_AUTHORIZED', false),
        'timeout_seconds' => (int) env('AI_TIMEOUT_SECONDS', 8),
        'max_retries' => (int) env('AI_MAX_RETRIES', 2),
        'retry_delay_ms' => (int) env('AI_RETRY_DELAY_MS', 200),
        'rate_limit_per_minute' => (int) env('AI_RATE_LIMIT_PER_MINUTE', 30),
        'queue_name' => env('AI_QUEUE_NAME', 'ai-analytics'),
    ],

];
