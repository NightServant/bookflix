<?php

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
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        // The private bucket for reader files, comic archives, exports and (optionally) Livewire temporary uploads: Supabase Storage through its S3 API, or any S3-compatible store.
        // Point a disk setting at it (BOOKFLIX_READER_DISK=s3, BOOKFLIX_EXPORT_DISK=s3, LIVEWIRE_TEMPORARY_UPLOAD_DISK=s3). Files are private: the app hands out presigned links of a few
        // minutes only after its own checks. Supabase wants path-style addressing and its own endpoint (https://<project>.storage.supabase.co/storage/v1/s3) and region.
        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', true),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Signed licence agreements (Phase 9): private, with no URL; an admin downloads one through its own route. On a host whose own disk does not last,
        // set BOOKFLIX_LICENSE_DISK=s3 to keep them in the private bucket.
        'licenses' => [
            'driver' => 'local',
            'root' => storage_path('app/private/licenses'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // The harvester's raw files (D2-2): downloads, and the quarantine for files that failed a check (kept, never served). Private, with no URL; local by
        // default, or its own bucket with HARVEST_RAW_DRIVER=s3 and the HARVEST_AWS_* values.
        'harvest-raw' => [
            'driver' => env('HARVEST_RAW_DRIVER', 'local'),
            'root' => storage_path('app/harvest-raw'),
            'key' => env('HARVEST_AWS_ACCESS_KEY_ID'),
            'secret' => env('HARVEST_AWS_SECRET_ACCESS_KEY'),
            'region' => env('HARVEST_AWS_DEFAULT_REGION'),
            'bucket' => env('HARVEST_AWS_BUCKET'),
            'endpoint' => env('HARVEST_AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('HARVEST_AWS_USE_PATH_STYLE_ENDPOINT', true),
            'visibility' => 'private',
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
