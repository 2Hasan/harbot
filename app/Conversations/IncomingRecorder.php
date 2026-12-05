<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Enums\MessageDirection;
use App\Enums\MessageType;
use App\Models\Bot;
use App\Models\Chat;
use App\Models\Message;
use App\Models\TelegramUser;

/**
 * Records what users send to a bot (§5): messages, captions, commands, callback presses, and edits.
 *
 * Runs as the first pipeline stage, so every update is recorded before anything else decides what to do with it.
 * Edits are stored on the original message and marked. A repeated copy of a stored message changes nothing.
 */
final class IncomingRecorder
{
    public function __construct(private readonly ConversationLedger $ledger) {}

    /**
     * @param  array<mixed>  $update  A Telegram update, as an array.
     */
    public function record(Bot $bot, array $update): void
    {
        $member = $update['my_chat_member'] ?? null;

        if (is_array($member)) {
            $this->memberChanged($bot, $member);

            return;
        }

        if (is_array($update['message'] ?? null)) {
            $this->message($bot, $update['message'], edited: false);

            return;
        }

        if (is_array($update['edited_message'] ?? null)) {
            $this->message($bot, $update['edited_message'], edited: true);

            return;
        }

        if (is_array($update['callback_query'] ?? null)) {
            $this->callback($bot, $update['callback_query']);
        }
    }

    /**
     * @param  array<mixed>  $message
     */
    private function message(Bot $bot, array $message, bool $edited): void
    {
        $chatData = $message['chat'] ?? null;

        if (! is_array($chatData)) {
            return;
        }

        $chat = $this->ledger->chat($bot, $chatData);
        $user = $this->sender($message);
        $telegramMessageId = is_int($message['message_id'] ?? null) ? $message['message_id'] : null;
        $existing = $telegramMessageId === null ? null : $this->findIncoming($bot, $chat, $telegramMessageId);

        if ($edited && $existing !== null) {
            $content = MessageContent::of($message);

            $existing->update([
                'type' => $content->type->value,
                'text' => $content->text,
                'search_text' => ArabicText::normalize($content->text),
                'file_id' => $content->fileId,
                'is_edited' => true,
                'edited_at' => now(),
            ]);
        } elseif ($existing === null) {
            $content = MessageContent::of($message);

            Message::query()->create([
                'bot_id' => $bot->id,
                'chat_id' => $chat->id,
                'telegram_user_id' => $user?->id,
                'direction' => MessageDirection::In->value,
                'telegram_message_id' => $telegramMessageId,
                'type' => $content->type->value,
                'text' => $content->text,
                'search_text' => ArabicText::normalize($content->text),
                'file_id' => $content->fileId,
                'is_edited' => $edited,
                'edited_at' => $edited ? now() : null,
            ]);
        }

        $this->afterInteraction($bot, $chat->isPrivate(), $user, countsAsMessage: $existing === null);
    }

    /**
     * @param  array<mixed>  $callback
     */
    private function callback(Bot $bot, array $callback): void
    {
        $user = $this->sender($callback);
        $messageData = $callback['message'] ?? null;
        $chatData = is_array($messageData) ? ($messageData['chat'] ?? null) : null;

        if (! is_array($chatData)) {
            // An inline message has no chat of its own. Only the interaction is kept.
            if ($user !== null) {
                $this->ledger->touch($bot, $user, countsAsMessage: true);
            }

            return;
        }

        $chat = $this->ledger->chat($bot, $chatData);
        $data = is_string($callback['data'] ?? null) ? $callback['data'] : '';

        Message::query()->create([
            'bot_id' => $bot->id,
            'chat_id' => $chat->id,
            'telegram_user_id' => $user?->id,
            'direction' => MessageDirection::In->value,
            'type' => MessageType::Callback->value,
            'text' => $data,
            'search_text' => ArabicText::normalize($data),
        ]);

        $this->afterInteraction($bot, $chat->isPrivate(), $user, countsAsMessage: true);
    }

    /**
     * A user's status changed in a private chat: blocking the bot, or unblocking it. Groups do not change the status.
     *
     * @param  array<mixed>  $change
     */
    private function memberChanged(Bot $bot, array $change): void
    {
        $chatData = $change['chat'] ?? null;

        if (! is_array($chatData)) {
            return;
        }

        $newMember = $change['new_chat_member'] ?? null;
        $status = is_array($newMember) && is_string($newMember['status'] ?? null) ? $newMember['status'] : null;

        $chat = $this->ledger->chat($bot, $chatData, $status);
        $user = $this->sender($change);

        if ($user === null) {
            return;
        }

        $this->ledger->touch($bot, $user, countsAsMessage: false);

        if (! $chat->isPrivate()) {
            return;
        }

        if (in_array($status, ['kicked', 'left'], true)) {
            $this->ledger->blocked($bot, $user->telegram_id);
        } elseif (in_array($status, ['member', 'administrator', 'creator', 'restricted'], true)) {
            $this->ledger->reactivate($bot, $user->telegram_id);
        }
    }

    /**
     * The sender of an update part, when it has one.
     *
     * @param  array<mixed>  $data
     */
    private function sender(array $data): ?TelegramUser
    {
        $from = $data['from'] ?? null;

        return is_array($from) ? $this->ledger->user($from) : null;
    }

    /**
     * Keeps the user's record current, and returns a blocked user to active when they write in a private chat.
     */
    private function afterInteraction(Bot $bot, bool $isPrivate, ?TelegramUser $user, bool $countsAsMessage): void
    {
        if ($user === null) {
            return;
        }

        $this->ledger->touch($bot, $user, $countsAsMessage);

        if ($isPrivate) {
            $this->ledger->reactivate($bot, $user->telegram_id);
        }
    }

    private function findIncoming(Bot $bot, Chat $chat, int $telegramMessageId): ?Message
    {
        return Message::query()
            ->where('bot_id', $bot->id)
            ->where('chat_id', $chat->id)
            ->where('telegram_message_id', $telegramMessageId)
            ->where('direction', MessageDirection::In->value)
            ->first();
    }
}
