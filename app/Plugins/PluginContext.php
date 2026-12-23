<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Conversations\UserTags;
use App\Models\Bot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use LogicException;
use SergiX44\Nutgram\Nutgram;

/**
 * The only way a plugin talks to the system (§4). A context is made for each handler run, so it always
 * describes the update being handled.
 */
final class PluginContext
{
    private const CONVERSATION_SECONDS = 43200;

    public function __construct(
        private readonly Bot $bot,
        private readonly string $slug,
        private readonly PluginNutgram $nutgram,
    ) {}

    public function bot(): Bot
    {
        return $this->bot;
    }

    /**
     * True during a bot simulator turn. A plugin that calls an outside service should skip the call then (§9).
     */
    public function isSimulation(): bool
    {
        return $this->nutgram->isSimulation();
    }

    /**
     * Puts a tag on the user who is talking to the bot. A tag that does not exist yet is created (§9).
     */
    public function addTag(string $name): bool
    {
        $userId = $this->userId();

        return $userId !== null && app(UserTags::class)->add($this->bot, $userId, $name);
    }

    /**
     * Takes a tag off the user who is talking to the bot (§9).
     */
    public function removeTag(string $name): bool
    {
        $userId = $this->userId();

        return $userId !== null && app(UserTags::class)->remove($this->bot, $userId, $name);
    }

    public function plugin(): string
    {
        return $this->slug;
    }

    public function chatId(): ?int
    {
        return $this->nutgram->chatId();
    }

    public function userId(): ?int
    {
        return $this->nutgram->userId();
    }

    public function isPrivateChat(): bool
    {
        return PluginCall::isPrivateChat($this->nutgram);
    }

    /**
     * A setting the owner filled in: this bot's, or the one shared by every bot. A secret comes back decrypted. While
     * nothing is saved, $default, and then the field's own default.
     */
    public function setting(string $key, mixed $default = null): mixed
    {
        return app(PluginSettings::class)->value($this->bot, $this->slug, $key, $default);
    }

    /**
     * Writes to the log with the bot and the plugin attached.
     *
     * @param  array<string, mixed>  $context
     */
    public function log(string $message, array $context = []): void
    {
        Log::info($message, ['bot_id' => $this->bot->id, 'plugin' => $this->slug, ...$context]);
    }

    /**
     * A value that belongs to this plugin on this bot only.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return Cache::get($this->cacheKey($key), $default);
    }

    public function put(string $key, mixed $value, int $seconds = 3600): void
    {
        Cache::put($this->cacheKey($key), $value, $seconds);
    }

    public function forget(string $key): void
    {
        Cache::forget($this->cacheKey($key));
    }

    /**
     * Starts a conversation with the user in this chat. The next messages go to $step. A new conversation
     * replaces the old one, and only one conversation is active per user per bot (D-013).
     *
     * The step receives (Nutgram $bot, PluginContext $context). Its closure is stored between updates, so
     * it must not capture the plugin object or anything that cannot be serialized.
     *
     * @param  callable(Nutgram, PluginContext): void  $step
     */
    public function startConversation(callable $step): void
    {
        $chatId = $this->chatId();
        $userId = $this->userId();

        if ($chatId === null || $userId === null) {
            throw new LogicException('A conversation needs a chat and a user in the current update.');
        }

        $botId = $this->bot->id;
        $slug = $this->slug;

        $stored = static function (Nutgram $bot) use ($step, $slug, $botId): void {
            if (! $bot instanceof PluginNutgram) {
                return;
            }

            $owner = Bot::withTrashed()->find($botId);

            if ($owner === null) {
                return;
            }

            PluginCall::run($slug, $owner, $bot, static function (PluginContext $context) use ($step, $bot): mixed {
                $step($bot, $context);

                return null;
            });
        };

        $this->nutgram->stepConversation($stored, $userId, $chatId);

        Cache::put($this->ownerKey($chatId, $userId), $slug, self::CONVERSATION_SECONDS);
    }

    public function endConversation(): void
    {
        $chatId = $this->chatId();
        $userId = $this->userId();

        if ($chatId === null || $userId === null) {
            return;
        }

        $this->nutgram->endConversation($userId, $chatId);
        Cache::forget($this->ownerKey($chatId, $userId));
    }

    private function cacheKey(string $key): string
    {
        return 'plugin:'.$this->slug.':'.$this->bot->id.':'.$key;
    }

    private function ownerKey(int $chatId, int $userId): string
    {
        return 'telegram:conversation-owner:'.$this->bot->id.':'.$chatId.':'.$userId;
    }
}
