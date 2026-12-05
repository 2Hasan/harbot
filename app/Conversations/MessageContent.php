<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Enums\MessageType;

/**
 * Reads what a Telegram message holds: its kind, its text or caption, and the file id of its media (§5).
 *
 * Media is recorded by kind and file id only. Files are never downloaded.
 */
final class MessageContent
{
    /**
     * The keys that mark a kind of content. The first one present decides the type.
     *
     * @var array<string, MessageType>
     */
    private const KINDS = [
        'photo' => MessageType::Photo,
        'animation' => MessageType::Animation,
        'video' => MessageType::Video,
        'video_note' => MessageType::VideoNote,
        'audio' => MessageType::Audio,
        'voice' => MessageType::Voice,
        'document' => MessageType::Document,
        'sticker' => MessageType::Sticker,
        'contact' => MessageType::Contact,
        'location' => MessageType::Location,
        'poll' => MessageType::Poll,
    ];

    /**
     * @param  array<mixed>  $message  A Telegram message.
     * @param  array<mixed>  $fallback  The request the bot sent, used for the text when the result does not carry it.
     */
    public static function of(array $message, array $fallback = []): StoredContent
    {
        $kind = null;

        foreach (self::KINDS as $key => $candidate) {
            if (array_key_exists($key, $message)) {
                $kind = $key;
                break;
            }
        }

        if ($kind !== null) {
            $type = self::KINDS[$kind];
        } elseif (self::hasText($message) || self::hasText($fallback)) {
            $type = MessageType::Text;
        } else {
            $type = MessageType::Other;
        }

        return new StoredContent(
            type: $type,
            text: self::textOf($kind, $message, $fallback),
            fileId: self::fileIdOf($kind, $message),
        );
    }

    /**
     * @param  array<mixed>  $message
     * @param  array<mixed>  $fallback
     */
    private static function textOf(?string $kind, array $message, array $fallback): ?string
    {
        if ($kind === 'poll') {
            $poll = $message['poll'] ?? null;
            $question = is_array($poll) ? ($poll['question'] ?? null) : null;

            return is_string($question) ? $question : null;
        }

        if ($kind === 'contact' || $kind === 'location') {
            return null;
        }

        return self::textField($message) ?? self::textField($fallback);
    }

    /**
     * @param  array<mixed>  $message
     */
    private static function fileIdOf(?string $kind, array $message): ?string
    {
        if ($kind === null || in_array($kind, ['contact', 'location', 'poll'], true)) {
            return null;
        }

        if ($kind === 'photo') {
            $sizes = $message['photo'] ?? null;

            // The last size is the largest one.
            $largest = is_array($sizes) && $sizes !== [] ? end($sizes) : null;

            return is_array($largest) ? self::stringField($largest, 'file_id') : null;
        }

        $media = $message[$kind] ?? null;

        return is_array($media) ? self::stringField($media, 'file_id') : null;
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function hasText(array $data): bool
    {
        return self::textField($data) !== null;
    }

    /**
     * The text of a message, or its caption for media.
     *
     * @param  array<mixed>  $data
     */
    private static function textField(array $data): ?string
    {
        return self::stringField($data, 'text') ?? self::stringField($data, 'caption');
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function stringField(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) ? $value : null;
    }
}
