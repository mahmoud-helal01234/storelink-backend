<?php

return [
    'onesignal' => [
        'store' => ['app_id' => env('STORE_OS_APP_ID'), 'token' => env('STORE_OS_TOKEN')],
        'client' => ['app_id' => env('CLIENT_OS_APP_ID'), 'token' => env('CLIENT_OS_TOKEN')],
    ],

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

    'google' => [
        'mobile_web_client_id' => env('GOOGLE_MOBILE_WEB_CLIENT_ID', '875564294273-7fu09me173puo32toi8esclnuk8sqvjt.apps.googleusercontent.com'),
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        // 'redirect' => env('GOOGLE_REDIRECT'),
        'redirect' => null
    ],
    'facebook' => [
        'mobile_app_id' => env('FACEBOOK_MOBILE_APP_ID', '1224400833044331'),
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        //'redirect' => env('FACEBOOK_REDIRECT_URI'),
        'redirect' => null
    ],
    'apple' => [
        'client_id' => env('APPLE_CLIENT_ID'),
        // Native Apple ID tokens use each app's bundle identifier as audience.
        'mobile_client_ids' => array_values(array_filter(array_map(
            'trim',
            explode(',', env('APPLE_MOBILE_CLIENT_IDS', 'com.storelink.client,com.storelink.business'))
        ))),
        'client_secret' => env('APPLE_CLIENT_SECRET'),
        //'redirect' => env('APPLE_REDIRECT_URI'),
        'redirect' => null
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

];
