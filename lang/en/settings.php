<?php

/*
|--------------------------------------------------------------------------
| The owner's settings in the panel (§12, Settings).
|--------------------------------------------------------------------------
*/

return [

    'navigation' => 'Settings',
    'title' => 'Settings',
    'saved' => 'Settings saved.',
    'not_set' => 'Not set',

    'account' => [
        'heading' => 'Account',
        'edit' => 'Edit account',
        'name' => 'Name',
        'email' => 'Email',
        'saved' => 'Account saved.',
    ],

    'password' => [
        'change' => 'Change password',
        'current' => 'Current password',
        'new' => 'New password',
        'confirm' => 'Confirm new password',
        'help' => 'At least 12 characters.',
        'changed' => 'The password was changed, and you were signed out of the other sessions.',
    ],

    'two_factor' => [
        'heading' => 'Two-factor authentication',
        'on' => 'On. A code from your authenticator app is required at sign-in.',
        'off' => 'Off. Turn it on to protect sign-in to the panel.',
        'manage' => 'Manage two-factor authentication',
    ],

    'general' => [
        'heading' => 'General settings',
        'edit' => 'Edit settings',
        'owner' => 'Your Telegram ID',
        'owner_help' => 'Send /start to the alerts bot first, then enter your ID here. It is also used for test messages, to bypass maintenance mode, and to exempt your account from the message limit.',
        'language' => 'Interface language',
        'language_help' => 'The panel and the bot’s replies use this language. A running bot:poll process uses it after it restarts.',
        'languages' => [
            'en' => 'English',
            'ar' => 'العربية',
        ],
        'time_zone' => 'Default time zone',
        'time_zone_help' => 'New bots start with this time zone. You can change it for each bot.',
        'unknown_reply' => 'Reply to unknown commands',
        'unknown_reply_help' => 'Sent in private chats when a user sends an unknown command. Leave it empty to use the default text. Up to 500 characters.',
        'built_in' => 'Built-in default text',
    ],

    'links' => [
        'heading' => 'Alerts and message retention',
        'alerts_summary' => 'Bot: :bot. Enabled types: :on of :total.',
        'retention_summary' => 'Messages older than :days days are deleted.',
        'manage' => 'Manage',
    ],

];
