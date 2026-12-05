<?php

declare(strict_types=1);

namespace App\Broadcasts;

use App\Enums\MessageSource;
use App\Models\Bot;
use App\Telegram\BotClientFactory;
use App\Telegram\Outgoing\OutgoingSource;
use Illuminate\Support\Facades\Storage;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;

/**
 * One Telegram call that delivers a broadcast message to one chat (§7). Every send is recorded with its source.
 */
final class BroadcastSender
{
    public const DISK = 'local';

    public function __construct(private readonly BotClientFactory $clients) {}

    /**
     * Sends the content to one chat. When the send uploads the photo, its file_id is returned, so the caller keeps it
     * for the other recipients. Telegram's refusal is thrown unchanged, so the caller can read its code.
     */
    public function send(Bot $bot, BroadcastContent $content, int $chatId, MessageSource $source): ?string
    {
        return OutgoingSource::using($source, function () use ($bot, $content, $chatId): ?string {
            $client = $this->clients->make($bot->token, $bot->username, $bot);
            $markup = $content->markup();

            if (! $content->hasPhoto()) {
                $client->sendMessage($content->text, chat_id: $chatId, parse_mode: 'HTML', reply_markup: $markup);

                return null;
            }

            $photoPath = (string) $content->photoPath;
            $photo = $content->photoFileId ?? InputFile::makeFromString(
                Storage::disk(self::DISK)->get($photoPath) ?? throw new \RuntimeException('The broadcast photo is missing.'),
                basename($photoPath),
            );

            $message = $client->sendPhoto(
                $photo,
                chat_id: $chatId,
                caption: $content->text,
                parse_mode: 'HTML',
                reply_markup: $markup,
            );

            if ($content->photoFileId !== null || $message === null || $message->photo === null) {
                return null;
            }

            $largest = end($message->photo);

            return $largest === false ? null : $largest->file_id;
        });
    }
}
