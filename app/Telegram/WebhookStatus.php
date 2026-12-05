<?php

declare(strict_types=1);

namespace App\Telegram;

use Carbon\CarbonImmutable;

/**
 * The webhook health fields from getWebhookInfo that the panel shows (§3).
 */
final readonly class WebhookStatus
{
    public function __construct(
        public int $pendingUpdates,
        public ?string $lastErrorMessage,
        public ?CarbonImmutable $lastErrorAt,
    ) {}
}
