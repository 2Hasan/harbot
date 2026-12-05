<?php

declare(strict_types=1);

namespace App\Operations;

use App\Enums\AlertType;
use App\Models\Bot;
use App\Settings\AppSettings;

/**
 * The owner's own settings for operations (§6): the owner's Telegram id, the alerts bot, and which alerts are on.
 *
 * The owner id is also exempt from flood control, and gets maintenance mode bypassed for testing.
 */
final class OperatorSettings
{
    public const OWNER = 'operator.telegram_id';

    public const ALERTS_BOT = 'operator.alerts_bot_id';

    public const ALERT_TYPES = 'operator.alert_types';

    public function __construct(private readonly AppSettings $settings) {}

    public function ownerTelegramId(): ?int
    {
        $value = $this->settings->get(self::OWNER);

        return is_int($value) ? $value : null;
    }

    public function setOwnerTelegramId(?int $telegramId): void
    {
        $this->settings->set(self::OWNER, $telegramId);
    }

    public function isOwner(int $telegramId): bool
    {
        return $this->ownerTelegramId() === $telegramId;
    }

    /**
     * The bot that sends the alerts, when it still exists. It has to be active to send.
     */
    public function alertsBot(): ?Bot
    {
        $id = $this->settings->get(self::ALERTS_BOT);

        return is_int($id) ? Bot::query()->find($id) : null;
    }

    public function setAlertsBotId(?int $botId): void
    {
        $this->settings->set(self::ALERTS_BOT, $botId);
    }

    /**
     * Every alert is on until it is switched off.
     */
    public function alertTypeEnabled(AlertType $type): bool
    {
        return $this->alertTypes()[$type->value];
    }

    /**
     * @return array<string, bool>
     */
    public function alertTypes(): array
    {
        $stored = $this->settings->get(self::ALERT_TYPES, []);
        $stored = is_array($stored) ? $stored : [];

        $types = [];

        foreach (AlertType::cases() as $type) {
            $types[$type->value] = array_key_exists($type->value, $stored) ? (bool) $stored[$type->value] : true;
        }

        return $types;
    }

    /**
     * @param  array<string, bool>  $types
     */
    public function setAlertTypes(array $types): void
    {
        $this->settings->set(self::ALERT_TYPES, $types);
    }
}
