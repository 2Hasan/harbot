<?php

/*
|--------------------------------------------------------------------------
| Messages the bots send to users, and errors from the Telegram client.
|--------------------------------------------------------------------------
|
| Called from app/Telegram and app/Plugins. These are the system's own replies; plugins bring their own text.
|
*/

return [

    'commands' => [
        'start' => 'Start the conversation',
        'help' => 'Show help',
    ],

    'replies' => [
        'start' => 'Hello. Send /help to see what I can do.',
        'help_heading' => 'Available commands:',
        'unknown_command' => 'This command is not known. Send /help to see the available commands.',
        'callback_unhandled' => 'This button no longer works.',
        'callback_failed' => 'This action could not be completed. Try again.',
        'plugin_failed' => 'An error occurred while handling your request. Try again in a moment.',
    ],

    'errors' => [
        'invalid_token' => 'The token is not valid. Copy it from BotFather and try again.',
        'unreachable' => 'Could not reach Telegram. Try again in a moment.',
    ],

];
