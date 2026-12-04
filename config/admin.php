<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Owner account
    |--------------------------------------------------------------------------
    |
    | The single admin account, created by `php artisan admin:create` from these
    | values (§11). They come from .env and are never committed. The password is
    | stored only as a bcrypt hash.
    |
    */

    'name' => env('ADMIN_NAME', 'Owner'),
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),

];
