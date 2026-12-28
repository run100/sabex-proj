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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'roblox' => [
        'client_id' => env('ROBLOX_CLIENT_ID'),
        'client_secret' => env('ROBLOX_CLIENT_SECRET'),
        'redirect' => env('ROBLOX_REDIRECT_URI', 'http://www.sabex.lab/auth/roblox/callback'),
        'authorize' => 'https://apis.roblox.com/oauth/v1/authorize',
        'token' => 'https://apis.roblox.com/oauth/v1/token',
        'userinfo' => 'https://apis.roblox.com/oauth/v1/userinfo',
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'sab' => [
        'seasonal_theme' => env('SAB_SEASONAL_THEME', 'auto'),
    ],

    'scraper_api' => [
        'key' => env('SCRAPER_API_KEY'),
        'url' => env('SCRAPER_API_URL', 'https://api.scraperapi.com'),
        'timeout' => (int) env('SCRAPER_API_TIMEOUT', 75),
    ],

];
