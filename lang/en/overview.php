<?php

/*
|--------------------------------------------------------------------------
| The overview: what needs attention first, then the last 24 hours (§12).
|--------------------------------------------------------------------------
*/

return [

    'navigation' => 'Overview',

    'title' => 'Overview',

    'attention' => [
        'heading' => 'Needs your attention',
        'empty' => 'Nothing needs your attention right now.',
        'health' => 'System checks that need follow-up',
        'failed_updates' => 'Updates that failed in the last 24 hours',
        'failed_tasks' => 'Plugin tasks that failed in the last 24 hours',
        'maintenance' => 'Bots in maintenance mode',
        'broadcasts' => 'Broadcasts being sent',
    ],

    'tones' => [
        'danger' => 'Urgent',
        'warning' => 'Needs follow-up',
        'neutral' => 'In progress',
    ],

    'activity' => [
        'heading' => 'Activity in the last 24 hours',
        'summary' => 'Updates handled: :updates, of which failed: :failed.',
        'commands' => 'Most used commands',
        'no_commands' => 'No command was used in the last 24 hours.',
        'chart' => 'Messages and active users',
        'incoming' => 'Incoming messages',
        'active_users' => 'Active users (all bots)',
    ],

];
