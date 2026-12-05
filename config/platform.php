<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Platform version (§4)
    |--------------------------------------------------------------------------
    |
    | The version of Harbot itself. A plugin's "requires" constraint must be satisfied by this version.
    |
    */

    'version' => '1.0.0',

    /*
    |--------------------------------------------------------------------------
    | Operations (§6)
    |--------------------------------------------------------------------------
    |
    | Defaults for a new bot's flood control and for alerts. A bot can change its own limits in the panel.
    |
    */

    'flood' => [
        'limit' => 20,
        'cooldown' => 60,
        // A user who hits the limit this many times is marked in the users table (§6).
        'repeat_threshold' => 3,
    ],

    'alerts' => [
        // Alerts of one kind are grouped: at most one per key in this window (§6).
        'group_seconds' => 600,
        // A webhook with at least this many waiting updates, and growing, raises an alert (§6).
        'pending_updates_threshold' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Broadcasts (§7)
    |--------------------------------------------------------------------------
    |
    | Telegram allows a bot about 30 messages a second. The limit is set below that, so replies to users still get through.
    | A recipient left "sending" for longer than the stuck window is closed as failed, since its outcome is unknown.
    |
    */

    'broadcasts' => [
        'per_second' => 20,
        'stuck_after_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Insight (§8)
    |--------------------------------------------------------------------------
    |
    | Update logs are pruned after the retention period. Statistics count days in the time zone below,
    | so a day starts at local midnight for the operator and not at midnight UTC.
    |
    */

    'update_log' => [
        'retention_days' => 30,
    ],

    'stats' => [
        'time_zone' => 'Asia/Bahrain',
    ],

];
