<?php

/*
|--------------------------------------------------------------------------
| Operations: flood control, maintenance, and alerts (§6).
|--------------------------------------------------------------------------
*/

return [

    'flood' => [
        'notice' => 'You sent many messages in a short time. I will ignore your messages for a few minutes, then the chat returns to normal.',
    ],

    'maintenance' => [
        'default' => 'The bot is under maintenance now. We will be back soon. Thank you for your patience.',
    ],

    'alerts' => [
        'types' => [
            'plugin_failure' => 'Plugin failure',
            'webhook' => 'Webhook',
            'failed_job' => 'Failed job',
            'queue_backlog' => 'Queue delay',
            'backup' => 'Backup',
            'plugin_lifecycle' => 'Plugin change',
            'broadcast' => 'Broadcast',
            'health' => 'System health',
        ],
        'test' => 'This is a test alert from Harbot. If you received it, the alerts channel works.',
        'plugin_failure' => 'The plugin “:plugin” failed :count times since the last alert about it.',
        'plugin_installed' => 'The plugin “:plugin” was installed, version :version.',
        'plugin_updated' => 'The plugin “:plugin” was updated to version :version.',
        'plugin_removed' => 'The plugin “:plugin” was removed.',
        'webhook_error' => 'Telegram reported an error in the webhook for the bot :bot (:count times): :error',
        'webhook_pending' => 'The number of pending updates for the bot :bot rose to :count.',
        'token_rejected' => 'Telegram no longer accepts the token of the bot :bot, so it has stopped answering. Copy the new token from BotFather and replace it on the bot page.',
        'failed_job' => 'The job “:job” failed on the queue “:queue” (:count times).',
        'queue_backlog' => 'A long wait on the queue “:queue” reached :seconds seconds.',
        'backup_failed' => 'The backup failed. Details are in the server log.',
        'link' => 'Details: :url',
    ],

    'panel' => [
        'alerts_nav' => 'Alerts',
        'alerts_title' => 'Alerts',
        'alerts_help' => 'One of your bots sends you a message when something needs attention.',
        'alerts_types' => 'Alert types',
        'alerts_channel' => 'Channel',
        'alerts_owner_link' => 'Set your Telegram ID in Settings',
        'alerts_incomplete' => 'No alert reaches you yet. Choose an alerts bot here, and set your Telegram ID in Settings. Until then, alerts are only written to the server log.',
        'state_on' => 'On',
        'state_off' => 'Off',
        'not_set' => 'Not set',
        'edit' => 'Edit settings',
        'send_test' => 'Send test alert',
        'saved' => 'Alert settings saved.',
        'test_sent' => 'The test alert arrived.',
        'test_failed' => 'The test alert could not be sent. Details are in the server log.',
        'alerts_bot' => 'Alerts bot',
        'alerts_bot_help' => 'An active bot that sends the alerts to you.',
        'backups_nav' => 'Backups',
        'backups_title' => 'Backups',
        'backups_help' => 'A daily copy of the database and the plugins folder. Copies of the last seven days and four weeks are kept.',
        'back_up_now' => 'Back up now',
        'download' => 'Download',
        'backup_name' => 'File',
        'backup_size' => 'Size',
        'backup_date' => 'Date',
        'no_backups' => 'No backups yet.',
        'backup_queued' => 'The backup has started in the queue.',
        'maintenance_start' => 'Turn on maintenance mode',
        'maintenance_stop' => 'Turn off maintenance mode',
        'maintenance_message' => 'Maintenance message',
        'maintenance_help' => 'Sent to users instead of replies. Leave it empty to use the default message.',
        'maintenance_on' => 'The bot is in maintenance mode',
        'maintenance_off' => 'The bot is running normally',
        'maintenance_saved' => 'Maintenance mode updated.',
        'limits' => 'Flood limits',
        'limit' => 'Maximum messages per minute',
        'cooldown' => 'Ignore period in seconds',
        'limits_saved' => 'Flood limits saved.',
        'out_of_range' => 'The value is outside the allowed range.',
        'maintenance' => 'Maintenance mode',
        'limit_hits' => 'Limit hits',
        'horizon' => 'Job queues',
        'operations_group' => 'Operations',
    ],

];
