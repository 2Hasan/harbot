<?php

/*
|--------------------------------------------------------------------------
| Broadcasts: composing, audience, scheduling, and progress (§7).
|--------------------------------------------------------------------------
*/

return [

    'navigation' => 'Broadcasts',

    'singular' => 'broadcast',

    'status' => [
        'draft' => 'Draft',
        'scheduled' => 'Scheduled',
        'sending' => 'Sending',
        'paused' => 'Paused',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ],

    'recipient_status' => [
        'pending' => 'Waiting to send',
        'sending' => 'Sending',
        'sent' => 'Sent',
        'failed' => 'Failed',
        'blocked' => 'Blocked the bot',
        'cancelled' => 'Cancelled',
    ],

    'errors' => [
        'text_required' => 'Write the message text.',
        'bot_required' => 'Choose the bot that sends the message.',
        'time_required' => 'Set the send time.',
        'time_invalid' => 'The send time is not valid.',
        'html_tag' => 'The text contains a tag that is not valid.',
        'html_unsupported_tag' => 'The tag :tag is not supported by Telegram.',
        'html_attribute' => 'An attribute is not allowed on the :tag tag.',
        'html_closing' => 'The closing tag :tag does not match the last open tag.',
        'html_unclosed' => 'The tag :tag is not closed.',
        'html_gt' => 'The > character must be written as &gt; in the text.',
        'html_lt' => 'The < character must be written as &lt; in the text.',
        'html_amp' => 'The & character must be written as &amp; in the text.',
        'too_long' => 'The text is longer than the limit of :limit characters.',
        'too_many_buttons' => 'There cannot be more than :max buttons.',
        'button_text' => 'Each button needs text, up to 64 characters.',
        'button_url' => 'The button link must start with http:// or https://.',
        'days' => 'The number of days must be between 1 and 3650.',
        'language' => 'The language code is not valid, such as ar or en.',
        'tags_overlap' => 'The same tag cannot be both included and excluded.',
        'time_in_past' => 'The send time must be in the future.',
        'bot_not_ready' => 'The bot is paused or under maintenance, so the broadcast cannot start now.',
        'not_startable' => 'This broadcast cannot be started in its current state.',
        'not_schedulable' => 'This broadcast cannot be scheduled in its current state.',
        'not_pausable' => 'This broadcast cannot be paused in its current state.',
        'not_resumable' => 'This broadcast is not paused.',
        'not_cancellable' => 'This broadcast cannot be cancelled in its current state.',
        'test_no_owner' => 'Set your Telegram ID on the alerts page first.',
        'test_failed' => 'The test could not be sent: :reason',
    ],

    'alerts' => [
        'finished' => 'Broadcast #:id for the bot :bot is complete: :sent sent, :failed failed, :blocked blocked the bot, out of :total recipients.',
        'cancelled' => 'Broadcast #:id for the bot :bot was cancelled after :sent of :total were sent.',
    ],

    'sections' => [
        'message' => 'Message',
        'audience' => 'Audience',
        'schedule' => 'Sending',
        'progress' => 'Progress',
    ],

    'fields' => [
        'bot' => 'Bot',
        'text' => 'Message text',
        'text_help' => 'Telegram HTML: <b>, <i>, <a href="…">, <code>, <pre>, and more. Write the characters <, >, and & as entities.',
        'photo' => 'Photo (optional)',
        'photo_help' => 'JPEG or PNG up to 5 MB. The photo is uploaded to Telegram once.',
        'buttons' => 'Link buttons (optional)',
        'buttons_help' => 'Up to 8 buttons. Each button is on its own line.',
        'button_text' => 'Button text',
        'button_url' => 'Link',
        'add_button' => 'New button',
        'preview' => 'Preview',
        'last_seen_days' => 'Seen within the last (days)',
        'last_seen_days_help' => 'Leave it empty for no limit.',
        'language' => 'Language code',
        'language_help' => 'For example ar or en. Leave it empty for no limit.',
        'include_tags' => 'Tags to include',
        'exclude_tags' => 'Tags to exclude',
        'audience' => 'Recipients',
        'audience_count' => ':count recipients',
        'pick_bot' => 'Choose the bot first to count the recipients.',
        'send_at' => 'Send time',
        'send_at_help' => 'In the bot time zone (:zone). Leave it empty to send right away.',
        'status' => 'Status',
        'total' => 'Recipients',
        'sent' => 'Sent',
        'failed' => 'Failed',
        'blocked' => 'Blocked the bot',
        'started_at' => 'Started at',
        'finished_at' => 'Finished at',
        'created_at' => 'Created at',
        'progress' => 'Progress',
        'waiting' => 'Waiting',
        'waiting_deleted' => 'The bot is deleted. Cancel the broadcast, or restore the bot before the scheduled time.',
        'waiting_maintenance' => 'The bot is under maintenance. The broadcast starts when it ends.',
        'waiting_inactive' => 'The bot is paused. The broadcast starts once you activate it.',
    ],

    'panel' => [
        'new' => 'New broadcast',
        'test' => 'Test',
        'save_draft' => 'Save as draft',
        'schedule' => 'Schedule',
        'send_now' => 'Send now',
        'test_sent' => 'The test was sent to your account.',
        'confirm_send' => 'It will be sent to :count recipients. Do you want to continue?',
        'started' => 'Sending has started.',
        'pause' => 'Pause',
        'paused' => 'Broadcast paused.',
        'resume' => 'Resume',
        'resumed' => 'Broadcast resumed.',
        'cancel' => 'Cancel',
        'cancelled' => 'Broadcast cancelled.',
        'confirm_cancel' => 'Messages that have not been sent yet will not be sent. Do you want to cancel?',
        'empty' => 'No broadcasts yet.',
        'empty_help' => 'A broadcast sends one message to the users of a bot.',
        'number' => 'Broadcast #:id',
        'keep' => 'Keep the broadcast',
    ],

];
