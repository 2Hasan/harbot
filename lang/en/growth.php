<?php

/*
|--------------------------------------------------------------------------
| Growth and developer tools: start links, scheduled plugin tasks (§9).
|--------------------------------------------------------------------------
*/

return [

    'start_links' => [
        'title' => 'Tracking links',
        'create' => 'New link',
        'name' => 'Name',
        'name_help' => 'For example: Instagram, or the ad channel.',
        'payload' => 'Identifier',
        'link' => 'Link',
        'new_users' => 'New users',
        'active_7' => 'Active after 7 days',
        'active_30' => 'Active after 30 days',
        'created' => 'Created at',
        'confirm_delete' => 'The link is deleted. The users who joined through it are not deleted. Do you want to delete it?',
        'empty' => 'No tracking links yet. Create a link for each source you want to measure.',
    ],

    'exports' => [
        'navigation' => 'Exports',
        'group' => 'Tools',
        'help' => 'Data is exported to CSV or Excel. The file is kept for 24 hours, then deleted.',
        'new' => 'New export',
        'kind' => 'Data type',
        'kinds' => [
            'users' => 'Users',
            'conversations' => 'Conversations',
        ],
        'bot' => 'Bot',
        'format' => 'Format',
        'from' => 'From date',
        'until' => 'To date',
        'telegram_id' => 'Telegram ID of the user (optional)',
        'telegram_id_help' => 'Leave it empty to export all the bot conversations.',
        'bot_required' => 'Choose the bot first.',
        'queued' => 'The export was added to the queue. Its file will appear here when it is ready.',
        'created' => 'Created at',
        'status' => [
            'label' => 'Status',
            'queued' => 'Queued',
            'ready' => 'Ready',
            'failed' => 'Failed',
        ],
        'expires' => 'Expires at',
        'error' => 'Error',
        'download' => 'Download',
        'empty' => 'No exports yet.',
        'empty_help' => 'Export the users or the conversations of a bot to a file.',
        'submit' => 'Export',
    ],

    'tasks' => [
        'title' => 'Scheduled tasks',
        'name' => 'Task',
        'schedule' => 'Schedule',
        'next' => 'Next run',
        'last' => 'Last run',
        'result' => 'Result',
        'ok' => 'Succeeded',
        'failed' => 'Failed',
        'run_now' => 'Run now',
        'queued' => ':count tasks were added to the queue.',
        'empty' => 'This plugin has no scheduled tasks.',
        'failed_alert' => 'The task “:task” failed in the plugin “:plugin” (:count times).',
    ],

];
