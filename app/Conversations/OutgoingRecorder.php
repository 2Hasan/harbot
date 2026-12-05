<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Enums\MessageDirection;
use App\Enums\MessageSource;
use App\Models\Bot;
use App\Models\Chat;
use App\Models\Message;
use App\Models\TelegramUser;

/**
 * Records what the bot sends (§5): messages, media, and edits of its own messages.
 *
 * Called by the Guzzle middleware for every successful send and edit, so plugins, broadcasts, tasks, and the panel
 * are all recorded without any of them logging anything themselves (D-016).
 */
final class OutgoingRecorder
{
    /** Edits that change the text or caption. A keyboard-only edit leaves the text as it was. */
    private const TEXT_EDITS = ['editMessageText', 'editMessageCaption', 'editMessageMedia'];

    public function __construct(private readonly ConversationLedger $ledger) {}

    /**
     * @param  array<mixed>  $sent  The fields the bot sent, when they can be read.
     * @param  array<mixed>  $result  A Telegram message, or a list of them for a media group.
     */
    public function record(Bot $bot, string $method, array $sent, array $result, MessageSource $source): void
    {
        $messages = array_is_list($result) ? $result : [$result];

        foreach ($messages as $message) {
            if (is_array($message) && is_array($message['chat'] ?? null) && is_int($message['message_id'] ?? null)) {
                $this->one($bot, $method, $sent, $message, $source);
            }
        }
    }

    /**
     * @param  array<mixed>  $sent
     * @param  array<mixed>  $message
     */
    private function one(Bot $bot, string $method, array $sent, array $message, MessageSource $source): void
    {
        $chatData = $message['chat'] ?? null;

        if (! is_array($chatData)) {
            return;
        }

        $chat = $this->ledger->chat($bot, $chatData);
        $telegramMessageId = is_int($message['message_id'] ?? null) ? $message['message_id'] : 0;
        $content = MessageContent::of($message, $sent);
        $payload = $this->payloadOf($message, $sent);

        if (str_starts_with($method, 'edit')) {
            $this->edited($bot, $chat, $method, $telegramMessageId, $content, $payload, $source);

            return;
        }

        Message::query()->create([
            'bot_id' => $bot->id,
            'chat_id' => $chat->id,
            'telegram_user_id' => $this->recipientOf($chat),
            'direction' => MessageDirection::Out->value,
            'source' => $source->value,
            'telegram_message_id' => $telegramMessageId,
            'type' => $content->type->value,
            'text' => $content->text,
            'search_text' => ArabicText::normalize($content->text),
            'file_id' => $content->fileId,
            'payload' => $payload,
        ]);
    }

    /**
     * @param  array{reply_markup?: array<mixed>}|null  $payload
     */
    private function edited(
        Bot $bot,
        Chat $chat,
        string $method,
        int $telegramMessageId,
        StoredContent $content,
        ?array $payload,
        MessageSource $source,
    ): void {
        $textEdit = in_array($method, self::TEXT_EDITS, true);

        $existing = Message::query()
            ->where('bot_id', $bot->id)
            ->where('chat_id', $chat->id)
            ->where('telegram_message_id', $telegramMessageId)
            ->where('direction', MessageDirection::Out->value)
            ->latest('id')
            ->first();

        if ($existing === null) {
            Message::query()->create([
                'bot_id' => $bot->id,
                'chat_id' => $chat->id,
                'telegram_user_id' => $this->recipientOf($chat),
                'direction' => MessageDirection::Out->value,
                'source' => $source->value,
                'telegram_message_id' => $telegramMessageId,
                'type' => $content->type->value,
                'text' => $content->text,
                'search_text' => ArabicText::normalize($content->text),
                'file_id' => $content->fileId,
                'payload' => $payload,
                'is_edited' => $textEdit,
                'edited_at' => $textEdit ? now() : null,
            ]);

            return;
        }

        $changes = ['payload' => $payload ?? $existing->payload];

        if ($textEdit) {
            $changes += [
                'type' => $content->type->value,
                'text' => $content->text,
                'search_text' => ArabicText::normalize($content->text),
                'file_id' => $content->fileId,
                'is_edited' => true,
                'edited_at' => now(),
            ];
        }

        $existing->update($changes);
    }

    /**
     * The keyboard the message carried, when it carried one. Other fields are not kept.
     *
     * @param  array<mixed>  $message
     * @param  array<mixed>  $sent
     * @return array{reply_markup: array<mixed>}|null
     */
    private function payloadOf(array $message, array $sent): ?array
    {
        $markup = $message['reply_markup'] ?? $sent['reply_markup'] ?? null;

        return is_array($markup) ? ['reply_markup' => $markup] : null;
    }

    /**
     * In a private chat the recipient is the user, so the message is linked to them.
     */
    private function recipientOf(Chat $chat): ?int
    {
        if (! $chat->isPrivate()) {
            return null;
        }

        $id = TelegramUser::query()->where('telegram_id', $chat->telegram_chat_id)->value('id');

        return is_int($id) ? $id : null;
    }
}
