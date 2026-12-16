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
    | Public HTML / document root (WhatsApp zip & shareable PDFs)
    |--------------------------------------------------------------------------
    |
    | Absolute path to the web-accessible document root (often public_html on
    | shared hosting). Leave empty to auto-detect public_html or fall back to
    | Laravel's public/ folder. Share files are written to {root}/pdfs/.
    |
    */
    'public_html_path' => env('PUBLIC_HTML_PATH'),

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
            // Must stay false: Laravel's built-in ServeFile also mounts /storage/{path}
            // and 403s unsigned requests, which blocks lab header/footer/signature URLs.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            // Served by routes/web.php /storage/{path} (auth + lab tenancy + decrypt).
            'serve' => false,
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
        'public_html' => [
            'driver' => 'local',
            // Defaults to Laravel's public storage so atomic shared-host deploys (shared/storage)
            // and direct patch uploads never split web uploads and desktop sync media.
            // Override via PUBLIC_HTML_STORAGE_ROOT only if your host uses a separate legacy folder.
            'root' => env('PUBLIC_HTML_STORAGE_ROOT', storage_path('app/public')),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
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
