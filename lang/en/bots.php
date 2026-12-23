<?php

/*
|--------------------------------------------------------------------------
| Bot management in the panel (§3).
|--------------------------------------------------------------------------
*/

return [

    'navigation' => 'Bots',
    'singular' => 'bot',
    'all' => 'All bots',
    'details' => 'Details',
    'webhook' => 'Webhook',
    'webhook_never_checked' => 'Not checked yet',
    'add' => 'Connect bot',
    'add_another' => 'Connect bot and start another',

    'status' => [
        'active' => 'Active',
        'paused' => 'Paused',
        'maintenance' => 'Maintenance',
        'error' => 'Error',
    ],

    'fields' => [
        'token' => 'Bot token',
        'token_help' => 'Copy it from BotFather. It is not shown in full after saving.',
        'name' => 'Name',
        'username' => 'Username',
        'telegram_id' => 'Telegram ID',
        'status' => 'Status',
        'time_zone' => 'Time zone',
        'webhook_url' => 'Webhook address',
        'webhook_pending' => 'Pending updates',
        'webhook_error' => 'Last webhook error',
        'webhook_error_at' => 'Time of last error',
        'webhook_checked_at' => 'Last check',
        'created_at' => 'Added on',
    ],

    'actions' => [
        'activate' => 'Activate',
        'more' => 'More',
        'edit' => 'Change time zone',
        'pause' => 'Pause',
        'delete' => 'Delete',
        'restore' => 'Restore',
        'delete_permanently' => 'Delete permanently',
        'refresh_info' => 'Refresh info',
        'check_webhook' => 'Check webhook',
        'replace_token' => 'Replace token',
        'drop_pending' => 'Discard pending updates',
        'confirm_username' => 'Type the username to confirm',
    ],

    'confirm' => [
        'delete' => 'The bot is removed from the panel, and its data is kept. You can restore it later.',
        'delete_permanently' => 'The bot and all its data are deleted permanently. This cannot be undone.',
    ],

    'notifications' => [
        'added' => 'Bot connected.',
        'activated' => 'Bot activated. The webhook and the commands are set.',
        'paused' => 'Bot paused.',
        'deleted' => 'Bot deleted.',
        'deleted_webhook_kept' => 'The bot was removed from the panel, but the webhook could not be removed from Telegram. The bot will ignore any update it receives.',
        'restored' => 'Bot restored with all its data. It stays paused until you activate it.',
        'permanently_deleted' => 'Bot and all its data deleted.',
        'info_refreshed' => 'Bot info refreshed.',
        'token_replaced' => 'Token replaced.',
        'webhook_checked' => 'Webhook checked.',
    ],

    'errors' => [
        'already_added' => 'This bot is already connected.',
        'token_format' => 'The token format is not valid. It must look like 123456:ABC…',
        'in_trash' => 'This bot is deleted. You can restore it with its data instead of connecting it again.',
        'token_mismatch' => 'This token does not belong to this bot.',
        'not_trashed' => 'This action cannot be applied to a bot that is not deleted.',
        'confirmation_mismatch' => 'The username you typed does not match the bot.',
    ],

    'audit' => [
        'added' => 'Bot connected',
        'activated' => 'Bot activated',
        'paused' => 'Bot paused',
        'deleted' => 'Bot deleted',
        'restored' => 'Bot restored',
        'deleted_permanently' => 'Bot deleted permanently',
        'info_refreshed' => 'Bot info refreshed',
        'token_replaced' => 'Bot token replaced',
    ],

];
