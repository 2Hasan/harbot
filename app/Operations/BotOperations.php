<?php

declare(strict_types=1);

namespace App\Operations;

use App\Audit\AuditLogger;
use App\Models\Bot;
use InvalidArgumentException;

/**
 * The operator's changes to a bot's operations settings (§6): maintenance mode and flood limits. Each change is audited.
 */
final class BotOperations
{
    public const MIN_LIMIT = 1;

    public const MAX_LIMIT = 1000;

    public const MIN_COOLDOWN = 1;

    public const MAX_COOLDOWN = 3600;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * An empty message keeps the default maintenance message.
     */
    public function startMaintenance(Bot $bot, ?string $message): void
    {
        $text = is_string($message) && trim($message) !== '' ? trim($message) : null;

        $bot->update(['in_maintenance' => true, 'maintenance_message' => $text]);

        $this->audit->record('bot.maintenance_started', $bot, ['message' => $text]);
    }

    public function endMaintenance(Bot $bot): void
    {
        $bot->update(['in_maintenance' => false]);

        $this->audit->record('bot.maintenance_ended', $bot);
    }

    /**
     * @throws InvalidArgumentException when a value is outside its allowed range
     */
    public function setLimits(Bot $bot, int $limit, int $cooldown): void
    {
        if ($limit < self::MIN_LIMIT || $limit > self::MAX_LIMIT) {
            throw new InvalidArgumentException('The flood limit is out of range.');
        }

        if ($cooldown < self::MIN_COOLDOWN || $cooldown > self::MAX_COOLDOWN) {
            throw new InvalidArgumentException('The cooldown is out of range.');
        }

        $before = ['flood_limit' => $bot->flood_limit, 'flood_cooldown' => $bot->flood_cooldown];

        $bot->update(['flood_limit' => $limit, 'flood_cooldown' => $cooldown]);

        $this->audit->record('bot.limits_changed', $bot, [
            'before' => $before,
            'after' => ['flood_limit' => $limit, 'flood_cooldown' => $cooldown],
        ]);
    }
}
