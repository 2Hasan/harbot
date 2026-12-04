<?php

namespace Tests\Support;

use App\Jobs\ProcessChatUpdates;
use App\Models\Bot;
use App\Telegram\BotRuntime;
use App\Telegram\Updates\ChatKey;
use App\Telegram\Updates\ChatUpdateQueue;

/**
 * Builds updates shaped like the ones Telegram sends, and delivers them the way the webhook does.
 */
final class Updates
{
    /**
     * @return array<string, mixed>
     */
    public static function message(int $updateId, int $chatId, string $text, string $chatType = 'private'): array
    {
        $entities = str_starts_with($text, '/')
            ? [['type' => 'bot_command', 'offset' => 0, 'length' => strlen(explode(' ', $text)[0])]]
            : [];

        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => $updateId,
                'date' => 1765000000,
                'chat' => self::chat($chatId, $chatType),
                'from' => ['id' => $chatId, 'is_bot' => false, 'first_name' => 'Ali'],
                'text' => $text,
                'entities' => $entities,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function edited(int $updateId, int $chatId, string $text): array
    {
        $message = self::message($updateId, $chatId, $text)['message'];

        return ['update_id' => $updateId, 'edited_message' => $message];
    }

    /**
     * @return array<string, mixed>
     */
    public static function callback(int $updateId, int $chatId, string $data): array
    {
        return [
            'update_id' => $updateId,
            'callback_query' => [
                'id' => (string) $updateId,
                'from' => ['id' => $chatId, 'is_bot' => false, 'first_name' => 'Ali'],
                'chat_instance' => 'test',
                'data' => $data,
                'message' => [
                    'message_id' => 1,
                    'date' => 1765000000,
                    'chat' => self::chat($chatId, 'private'),
                    'text' => 'menu',
                ],
            ],
        ];
    }

    /**
     * Queues the updates as the webhook does, then runs each chat's queue through the job.
     *
     * @param  list<array<string, mixed>>  $updates
     */
    public static function deliver(Bot $bot, array $updates): void
    {
        $queue = app(ChatUpdateQueue::class);
        $chats = [];

        foreach ($updates as $update) {
            $chat = ChatKey::fromUpdate($update);

            $updateId = is_int($update['update_id'] ?? null) ? $update['update_id'] : 0;

            $queue->push($bot->id, $chat, $updateId, json_encode($update, JSON_THROW_ON_ERROR));
            $chats[$chat] = $chat;
        }

        foreach ($chats as $chat) {
            (new ProcessChatUpdates($bot->id, $chat))->handle($queue, app(BotRuntime::class));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function chat(int $chatId, string $type): array
    {
        return $type === 'private'
            ? ['id' => $chatId, 'type' => 'private', 'first_name' => 'Ali']
            : ['id' => $chatId, 'type' => $type, 'title' => 'Test group'];
    }
}
