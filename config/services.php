<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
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

    // Every photo and clip is checked before anyone else sees it. "hold" (the
    // default) sends every upload to a host until a filter is connected;
    // "sightengine" checks automatically; "off" is for a local copy only.
    'photo_filter' => [
        'driver' => env('PHOTO_FILTER', 'hold'),
        'threshold' => (float) env('PHOTO_FILTER_THRESHOLD', 0.5),
    ],

    // Claude looks over a pile of uploads and recommends which to keep and
    // which lead each moment. Without a key, only near-identical shots and
    // clearly blurry ones are caught, on this server.
    'photo_eye' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('PHOTO_EYE_MODEL', 'claude-opus-5-6'),
    ],

    'sightengine' => [
        'user' => env('SIGHTENGINE_USER'),
        'secret' => env('SIGHTENGINE_SECRET'),
    ],

];
