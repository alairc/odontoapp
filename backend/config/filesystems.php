<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3". Never "visibility" =>
    | "public" (S-04).
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // No route serves these files: downloads go through a use case with a
            // signed, short-lived URL (S-04, RN-PRO-030).
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // Private S3 bucket of the clinical files and the clinic logo (ADR-0007,
        // ADR-0017). Reached only through the FileStorage port. Garage in
        // development and tests; an S3 provider with data in Brazil in production.
        'files' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => (bool) env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => true,
            'report' => false,
        ],

    ],

    /*
    | No public disk and no storage:link (S-04): nothing is ever written under
    | public/, and there is no public file area. Files are private and served
    | through signed URLs (RN-PRO-030).
    */
    'links' => [],

];
