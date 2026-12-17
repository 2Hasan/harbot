<?php

/*
|--------------------------------------------------------------------------
| Users and conversations in the panel (§5).
|--------------------------------------------------------------------------
*/

return [

    'status' => [
        'active' => 'Active',
        'blocked_bot' => 'Blocked the bot',
        'banned' => 'Banned',
    ],

    'sources' => [
        'plugin' => 'Plugin',
        'broadcast' => 'Broadcast',
        'panel' => 'Panel',
        'task' => 'Scheduled task',
        'system' => 'System',
    ],

    'types' => [
        'text' => 'Text',
        'callback' => 'Button press',
        'photo' => 'Photo',
        'video' => 'Video',
        'animation' => 'Animation',
        'audio' => 'Audio file',
        'voice' => 'Voice message',
        'document' => 'File',
        'sticker' => 'Sticker',
        'video_note' => 'Round video',
        'contact' => 'Contact',
        'location' => 'Location',
        'poll' => 'Poll',
        'other' => 'Other content',
    ],

    'panel' => [
        'tab' => 'Users',
        'name' => 'Name',
        'status' => 'Status',
        'tags' => 'Tags',
        'tag' => 'Tag',
        'messages' => 'Messages',
        'last_seen' => 'Last seen',
        'first_seen' => 'First seen',
        'telegram_id' => 'Telegram ID',
        'username' => 'Username',
        'search_messages' => 'Search this user’s messages',
        'conversation' => 'Conversation',
        'no_messages' => 'No messages yet.',
        'group' => 'In the group',
        'edited' => 'Edited',
        'reply' => 'Reply',
        'reply_text' => 'Reply text',
        'send_reply' => 'Send reply',
        'ban' => 'Ban user',
        'ban_confirm' => 'The bot will ignore this user’s messages and will not reply to them. You can unban the user later.',
        'unban' => 'Unban',
        'edit_tags' => 'Edit tags',
        'tag_name' => 'Tag name',
        'tag_color' => 'Tag color',
        'never' => 'Not seen yet',
    ],

    'notifications' => [
        'sent' => 'The reply was sent.',
        'blocked_send' => 'The message could not be sent, because the user has blocked the bot.',
        'failed_send' => 'The reply could not be sent. Try again in a moment.',
        'banned' => 'The user was banned.',
        'unbanned' => 'The user was unbanned.',
        'tags_saved' => 'Tags saved.',
    ],

    'list' => [
        'navigation' => 'Users',
        'help' => 'Everyone who has messaged one of your bots. Open a user to see the conversation and reply.',
        'bot' => 'Bot',
        'source' => 'Source',
        'filter_bot' => 'Bot',
        'filter_source' => 'Start link',
        'empty' => 'No users yet. They appear here when they message one of your bots.',
        'export' => 'Export users',
        'export_bot' => 'Bot',
    ],

    'retention' => [
        'navigation' => 'Message retention',
        'title' => 'Message retention',
        'current' => 'Messages older than :days days are deleted every day.',
        'edit' => 'Edit period',
        'period' => 'Kept for',
        'period_value' => ':days days',
        'stored' => 'Messages stored',
        'oldest' => 'Oldest message',
        'none' => 'No messages yet',
        'days' => 'Number of days',
        'help' => 'Between 1 day and 3650 days. The default is 90 days.',
        'saved' => 'Retention period saved.',
    ],

];
