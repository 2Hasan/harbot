<?php

declare(strict_types=1);

namespace App\Telegram\Updates;

/**
 * Picks the chat an update belongs to. Updates from one chat are processed in order; different
 * chats run in parallel (D-008).
 */
final class ChatKey
{
    /** Update types that carry their chat under the same path. */
    private const CHAT_FIELDS = [
        'message',
        'edited_message',
        'channel_post',
        'edited_channel_post',
        'my_chat_member',
        'chat_member',
        'chat_join_request',
        'business_message',
        'edited_business_message',
    ];

    /**
     * @param  array<string, mixed>  $update
     */
    public static function fromUpdate(array $update): string
    {
        foreach (self::CHAT_FIELDS as $field) {
            $chatId = self::chatId($update[$field] ?? null);

            if ($chatId !== null) {
                return (string) $chatId;
            }
        }

        $callback = $update['callback_query'] ?? null;

        $callbackChatId = self::chatId(is_array($callback) ? ($callback['message'] ?? null) : null);

        if ($callbackChatId !== null) {
            return (string) $callbackChatId;
        }

        // Inline callbacks and other updates without a chat are ordered per user.
        $userId = is_array($callback) ? self::userId($callback['from'] ?? null) : null;

        return $userId !== null ? 'user:'.$userId : 'global';
    }

    private static function chatId(mixed $item): ?int
    {
        if (! is_array($item)) {
            return null;
        }

        $chat = $item['chat'] ?? null;

        if (! is_array($chat)) {
            return null;
        }

        $id = $chat['id'] ?? null;

        return is_int($id) ? $id : null;
    }

    private static function userId(mixed $from): ?int
    {
        if (! is_array($from)) {
            return null;
        }

        $id = $from['id'] ?? null;

        return is_int($id) ? $id : null;
    }
}
