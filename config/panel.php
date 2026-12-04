<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Admin panel path
    |--------------------------------------------------------------------------
    |
    | The URL path of the admin panel, set from PANEL_PATH in .env (D-015).
    | Horizon is served under the same prefix, at /{path}/horizon.
    |
    */

    'path' => env('PANEL_PATH', 'admin'),

];
