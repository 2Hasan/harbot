<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Telegram Bot API client
    |--------------------------------------------------------------------------
    |
    | Options passed to the Guzzle client under every bot. Empty in production.
    | Tests use the "handler" option to answer Telegram requests from a queue.
    |
    */

    'client_options' => [],

    'timeout' => (int) env('TELEGRAM_TIMEOUT', 10),

    /*
    |--------------------------------------------------------------------------
    | Webhooks (§3)
    |--------------------------------------------------------------------------
    */

    'allowed_updates' => ['message', 'edited_message', 'callback_query', 'my_chat_member'],

    // How long an update_id stays in the duplicate filter, in seconds (48 hours).
    'update_memory' => 172800,

    // The time zone a new bot starts with, used by scheduled tasks and broadcasts (§3).
    'default_time_zone' => 'Asia/Bahrain',

];
