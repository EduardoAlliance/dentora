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
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    'messaging' => [
        // Shared secret expected in the X-Messaging-Secret header of inbound webhooks.
        'webhook_secret' => env('MESSAGING_WEBHOOK_SECRET'),

        // Driver per channel. Only stubs exist today; future: 'twilio' / 'meta_cloud'.
        'drivers' => [
            'email' => 'email',
            'sms' => 'stub',
            'whatsapp' => 'stub',
        ],
    ],

    // Single shared Meta Cloud API app used by every tenant. Tenants only register
    // their WhatsApp number; the account (phone_number_id) is resolved from here.
    'meta' => [
        'access_token' => env('META_CLOUD_ACCESS_TOKEN'),
        'verify_token' => env('META_CLOUD_VERIFY_TOKEN'),
        'waba_id' => env('META_CLOUD_WABA_ID'),
        'graph_version' => env('META_CLOUD_GRAPH_VERSION', 'v19.0'),
        // Embedded Signup (per-tenant WABA): used to exchange the OAuth code for a token.
        'app_id' => env('META_CLOUD_APP_ID'),
        'app_secret' => env('META_CLOUD_APP_SECRET'),
        'redirect_uri' => env('META_CLOUD_REDIRECT_URI'),
    ],

    // OAuth de Google Calendar por clínica (un token por tenant). El refresh_token
    // se renueva automáticamente con google/apiclient.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI'),
        'frontend_url' => env('GOOGLE_FRONTEND_URL', 'http://localhost:3000'),
    ],

    // MercadoPago para pagos de suscripción SaaS
    'mercadopago' => [
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'public_key' => env('MERCADOPAGO_PUBLIC_KEY'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
        'sandbox' => env('MERCADOPAGO_SANDBOX', true),
    ],

];
