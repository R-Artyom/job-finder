<?php

$syncPrefix = '/api/v1/sync';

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

    'elasticsearch' => [
        'host' => env('ELASTICSEARCH_HOST'),
        'username' => env('ELASTICSEARCH_USERNAME'),
        'password' => env('ELASTICSEARCH_PASSWORD'),
        'ca_bundle' => env('ELASTICSEARCH_CA_BUNDLE'),
    ],

    'sync' => [
        'url' => env('SYNC_URL'),
        'token' => env('SYNC_TOKEN'),
        'endpoints' => [
            'regions' => $syncPrefix.'/regions',
            'vacancy_counter' => $syncPrefix.'/vacancy-counter',
            'vacancies' => $syncPrefix.'/vacancies',
        ],
    ],

];
