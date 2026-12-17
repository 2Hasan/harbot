<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Plugin folders (§4)
    |--------------------------------------------------------------------------
    |
    | Each installed plugin lives in its own folder here, with a plugin.json and a src/ folder.
    |
    */

    'path' => env('PLUGINS_PATH', storage_path('plugins')),

    // Commands and slugs that belong to the system (§4, D-010).
    'reserved_commands' => ['start', 'help'],
    'reserved_slugs' => ['src', 'builds'],

    /*
    |--------------------------------------------------------------------------
    | Upload limits (§4, upload validation)
    |--------------------------------------------------------------------------
    */

    'max_upload_kilobytes' => 5120,
    'max_entries' => 200,
    'max_uncompressed_bytes' => 20 * 1024 * 1024,
    'max_compression_ratio' => 100,

    // Restart Horizon's workers after an install, update or uninstall, so no worker keeps old code (D-007).
    'restart_workers' => (bool) env('PLUGINS_RESTART_WORKERS', true),

];
