<?php

declare(strict_types=1);

namespace App\Settings;

/**
 * The panel's general settings (§12, Settings): the time zone a new bot starts with, and the reply to an unknown command.
 * Stored through AppSettings, so every change is audited (§8).
 */
final class GeneralSettings
{
    public const DEFAULT_TIME_ZONE = 'general.default_time_zone';

    public const UNKNOWN_COMMAND_REPLY = 'general.unknown_command_reply';

    public const MAX_REPLY_LENGTH = 500;

    public function __construct(private readonly AppSettings $settings) {}

    /**
     * The time zone a new bot starts with. Falls back to the configured zone when none is stored, or the stored one is not a valid zone.
     */
    public function defaultTimeZone(): string
    {
        $stored = $this->settings->get(self::DEFAULT_TIME_ZONE);

        return is_string($stored) && in_array($stored, timezone_identifiers_list(), true)
            ? $stored
            : config()->string('telegram.default_time_zone', 'Asia/Bahrain');
    }

    public function setDefaultTimeZone(string $timeZone): void
    {
        $this->settings->set(self::DEFAULT_TIME_ZONE, $timeZone);
    }

    /**
     * The reply to an unknown command in a private chat, or null when the built-in text should be used.
     */
    public function unknownCommandReply(): ?string
    {
        $stored = $this->settings->get(self::UNKNOWN_COMMAND_REPLY);

        return is_string($stored) && trim($stored) !== '' ? trim($stored) : null;
    }

    /**
     * An empty text clears the custom reply, so the built-in one is used again.
     */
    public function setUnknownCommandReply(?string $text): void
    {
        $trimmed = $text === null ? '' : trim($text);

        $this->settings->set(self::UNKNOWN_COMMAND_REPLY, $trimmed === '' ? null : $trimmed);
    }
}
