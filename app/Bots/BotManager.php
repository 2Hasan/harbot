<?php

declare(strict_types=1);

namespace App\Bots;

use App\Audit\AuditLogger;
use App\Enums\BotStatus;
use App\Models\Bot;
use App\Plugins\PluginAssignments;
use App\Settings\GeneralSettings;
use App\Telegram\BotCommands;
use App\Telegram\TelegramApi;
use App\Telegram\TelegramApiException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The bot lifecycle (§3): add by token, activate, pause, delete, restore, refresh, replace the token,
 * and check the webhook. Every change that matters is audited (§8).
 */
final class BotManager
{
    public function __construct(
        private readonly TelegramApi $api,
        private readonly AuditLogger $audit,
        private readonly BotCommands $commands,
        private readonly PluginAssignments $assignments,
        private readonly GeneralSettings $general,
    ) {}

    /**
     * Adds a bot from its token alone. The bot starts paused, so nothing is sent to Telegram until it is activated.
     *
     * @throws BotException when the bot already exists, or exists in the trash
     * @throws TelegramApiException when the token is not accepted
     */
    public function add(string $token): Bot
    {
        $identity = $this->api->getMe($token);

        $existing = Bot::withTrashed()->where('telegram_id', $identity->id)->first();

        if ($existing !== null) {
            throw $existing->trashed() ? BotException::inTrash($existing) : BotException::alreadyAdded();
        }

        $bot = Bot::query()->create([
            'telegram_id' => $identity->id,
            'username' => $identity->username,
            'name' => $identity->firstName,
            'token' => $token,
            'webhook_secret' => Str::random(48),
            'status' => BotStatus::Paused,
            'time_zone' => $this->general->defaultTimeZone(),
        ]);

        $this->audit->record('bot.added', $bot, ['username' => $identity->username]);
        $this->syncPhoto($bot);
        $this->assignments->ensureFor($bot);

        return $bot;
    }

    /**
     * Sets the commands and the webhook, then marks the bot active. Commands go first, so a failure
     * never leaves a webhook pointing at a bot that is still marked paused.
     */
    public function activate(Bot $bot): void
    {
        $this->publishWebhook($bot);

        $bot->update(['status' => BotStatus::Active]);
        $this->audit->record('bot.activated', $bot);
    }

    /**
     * Removes the webhook and marks the bot paused. The bot and its data stay in the system (§3).
     */
    public function pause(Bot $bot, bool $dropPendingUpdates): void
    {
        $this->api->deleteWebhook($bot->token, $dropPendingUpdates);

        $bot->update(['status' => BotStatus::Paused]);
        $this->audit->record('bot.paused', $bot, ['drop_pending_updates' => $dropPendingUpdates]);
    }

    /**
     * Soft-deletes the bot. Its webhook is removed first, on a best-effort basis: a deleted bot ignores
     * updates anyway, so a failed removal does not stop the delete.
     *
     * @return bool whether Telegram confirmed the webhook removal
     */
    public function delete(Bot $bot): bool
    {
        $removed = true;

        try {
            $this->api->deleteWebhook($bot->token);
        } catch (TelegramApiException) {
            $removed = false;
        }

        $bot->delete();
        $this->audit->record('bot.deleted', $bot, ['webhook_removed' => $removed]);

        return $removed;
    }

    /**
     * Brings a soft-deleted bot back with all its data. It comes back paused, so it is activated on purpose.
     */
    public function restore(Bot $bot): void
    {
        if (! $bot->trashed()) {
            throw BotException::notTrashed();
        }

        $bot->restore();
        $bot->update(['status' => BotStatus::Paused]);

        $this->audit->record('bot.restored', $bot);
    }

    /**
     * Permanently removes a soft-deleted bot. The panel requires the bot's username to be typed first (§3).
     */
    public function forceDelete(Bot $bot, string $confirmation): void
    {
        if (! $bot->trashed()) {
            throw BotException::notTrashed();
        }

        $typed = ltrim(trim($confirmation), '@');

        if ($bot->username === null || $typed === '' || strcasecmp($bot->username, $typed) !== 0) {
            throw BotException::confirmationMismatch();
        }

        $this->audit->record('bot.deleted_permanently', $bot, ['telegram_id' => $bot->telegram_id]);
        $this->removePhoto($bot);
        $bot->forceDelete();
    }

    /**
     * Re-reads the bot's name, username, and photo from Telegram, in case they changed in BotFather (§3).
     */
    public function refreshInfo(Bot $bot): void
    {
        $identity = $this->api->getMe($bot->token);

        if ($identity->id !== $bot->telegram_id) {
            throw BotException::tokenMismatch();
        }

        $before = ['name' => $bot->name, 'username' => $bot->username];

        $bot->update(['name' => $identity->firstName, 'username' => $identity->username]);
        $this->syncPhoto($bot);

        $this->audit->record('bot.info_refreshed', $bot, [
            'before' => $before,
            'after' => ['name' => $bot->name, 'username' => $bot->username],
        ]);
    }

    /**
     * Replaces a revoked token. The new token must belong to the same bot (same telegram_id).
     * An active bot's webhook is set again with the new token.
     */
    public function replaceToken(Bot $bot, string $token): void
    {
        $identity = $this->api->getMe($token);

        if ($identity->id !== $bot->telegram_id) {
            throw BotException::tokenMismatch();
        }

        $bot->update(['token' => $token]);

        if ($bot->isActive()) {
            $this->publishWebhook($bot);
        }

        $this->audit->record('bot.token_replaced', $bot);
    }

    /**
     * Reads the webhook health from Telegram and stores it, for the bot page and the bot list (§3).
     */
    public function checkWebhook(Bot $bot): void
    {
        $status = $this->api->webhookStatus($bot->token);

        $bot->update([
            'webhook_pending_updates' => $status->pendingUpdates,
            'webhook_last_error' => $status->lastErrorMessage,
            'webhook_last_error_at' => $status->lastErrorAt,
            'webhook_checked_at' => now(),
        ]);
    }

    /**
     * Sets the webhook and the commands again for an active bot. Used by bot:sync, for example after APP_URL changes
     * or after a bot was polled locally and its webhook was removed.
     */
    public function syncWebhook(Bot $bot): void
    {
        if (! $bot->isActive()) {
            return;
        }

        $this->publishWebhook($bot);
    }

    private function publishWebhook(Bot $bot): void
    {
        $this->api->setCommands($bot->token, $this->commands->forBot($bot));

        /** @var list<string> $allowedUpdates */
        $allowedUpdates = config()->array('telegram.allowed_updates', []);

        $this->api->setWebhook($bot->token, $bot->webhookUrl(), $bot->webhook_secret, $allowedUpdates);
    }

    /**
     * Stores the bot's profile photo. It is best effort: the bot mark stands in when there is no photo.
     */
    private function syncPhoto(Bot $bot): void
    {
        try {
            $bytes = $this->api->profilePhoto($bot->token, $bot->telegram_id);

            if ($bytes === null) {
                // The photo was removed on Telegram, or there never was one.
                $this->removePhoto($bot);

                return;
            }

            $path = 'bots/'.$bot->uuid.'.jpg';
            Storage::disk('public')->put($path, $bytes);
            $bot->update(['photo_path' => $path]);
        } catch (Throwable) {
            // Logged without the error text, which can contain the file URL and the token.
            Log::notice('Bot profile photo could not be stored.', ['bot_id' => $bot->id]);
        }
    }

    private function removePhoto(Bot $bot): void
    {
        if ($bot->photo_path === null) {
            return;
        }

        Storage::disk('public')->delete($bot->photo_path);
        $bot->update(['photo_path' => null]);
    }
}
