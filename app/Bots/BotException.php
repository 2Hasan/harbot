<?php

declare(strict_types=1);

namespace App\Bots;

use App\Models\Bot;
use RuntimeException;

/**
 * A rule the bot lifecycle refuses to break. The message is shown in the panel as is.
 */
class BotException extends RuntimeException
{
    /**
     * The soft-deleted bot that a new token matches, when the panel can offer to restore it.
     */
    public ?Bot $trashedBot = null;

    public static function alreadyAdded(): self
    {
        return new self(__('bots.errors.already_added'));
    }

    public static function inTrash(Bot $bot): self
    {
        $exception = new self(__('bots.errors.in_trash'));
        $exception->trashedBot = $bot;

        return $exception;
    }

    public static function tokenMismatch(): self
    {
        return new self(__('bots.errors.token_mismatch'));
    }

    public static function notTrashed(): self
    {
        return new self(__('bots.errors.not_trashed'));
    }

    public static function confirmationMismatch(): self
    {
        return new self(__('bots.errors.confirmation_mismatch'));
    }
}
