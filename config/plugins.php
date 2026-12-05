<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Plugin folders (§4)
    |--------------------------------------------------------------------------
    |
    | Each installed plugin lives in its own folder here, with a plugin.json and a src/ folder.
    | Phase 4 installs plugins into this folder; phase 3 only reads it.
    |
    */

    'path' => env('PLUGINS_PATH', storage_path('plugins')),

    // Commands and slugs that belong to the system (§4, D-010).
    'reserved_commands' => ['start', 'help'],
    'reserved_slugs' => ['src'],

];
