<?php

return [

    /*
     * Dit is de standaard opslagplek voor bestanden die Laravel moet bewaren.
     */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
     * Hier staat per opslagplek waar de bestanden staan en hoe Laravel erbij komt.
     */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
     * Dit zijn de koppelingen die Laravel maakt als openbare opslag via de webmap bereikbaar moet zijn.
     */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
