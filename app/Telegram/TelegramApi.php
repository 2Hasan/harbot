<?php

declare(strict_types=1);

namespace App\Telegram;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Exceptions\TelegramException;
use SergiX44\Nutgram\Telegram\Types\Command\BotCommand;
use Throwable;

/**
 * The Telegram calls the panel makes: adding a bot, webhooks, commands, and profile photos (§3).
 *
 * Every failure is turned into a TelegramApiException with a safe message. Nothing that
 * contains the token is passed on.
 */
final class TelegramApi
{
    public function __construct(private readonly BotClientFactory $clients) {}

    public function getMe(string $token): BotIdentity
    {
        $me = $this->call($token, fn (Nutgram $bot) => $bot->getMe());

        if ($me === null) {
            throw TelegramApiException::unreachable();
        }

        return new BotIdentity(id: $me->id, username: $me->username, firstName: $me->first_name);
    }

    /**
     * @param  list<string>  $allowedUpdates
     */
    public function setWebhook(string $token, string $url, string $secret, array $allowedUpdates): void
    {
        $this->call($token, fn (Nutgram $bot) => $bot->setWebhook(
            url: $url,
            allowed_updates: $allowedUpdates,
            secret_token: $secret,
        ));
    }

    public function deleteWebhook(string $token, bool $dropPendingUpdates = false): void
    {
        $this->call($token, fn (Nutgram $bot) => $bot->deleteWebhook(drop_pending_updates: $dropPendingUpdates));
    }

    public function webhookStatus(string $token): WebhookStatus
    {
        $info = $this->call($token, fn (Nutgram $bot) => $bot->getWebhookInfo());

        if ($info === null) {
            throw TelegramApiException::unreachable();
        }

        return new WebhookStatus(
            pendingUpdates: $info->pending_update_count,
            lastErrorMessage: $info->last_error_message,
            lastErrorAt: $info->last_error_date === null
                ? null
                : CarbonImmutable::createFromTimestamp($info->last_error_date),
        );
    }

    /**
     * @param  list<array{command: string, description: string}>  $commands
     */
    public function setCommands(string $token, array $commands): void
    {
        $botCommands = array_map(
            fn (array $command): BotCommand => new BotCommand($command['command'], $command['description']),
            $commands,
        );

        $this->call($token, fn (Nutgram $bot) => $bot->setMyCommands($botCommands));
    }

    /**
     * The bot's own profile photo as image bytes, or null when it has none.
     */
    public function profilePhoto(string $token, int $userId): ?string
    {
        $photos = $this->call($token, fn (Nutgram $bot) => $bot->getUserProfilePhotos(user_id: $userId, limit: 1));

        if ($photos === null || $photos->total_count === 0 || $photos->photos === []) {
            return null;
        }

        // The last size in the list is the largest one.
        $sizes = $photos->photos[0];
        $largest = end($sizes);

        if ($largest === false) {
            return null;
        }

        $file = $this->call($token, fn (Nutgram $bot) => $bot->getFile($largest->file_id));

        if ($file === null || $file->file_path === null) {
            return null;
        }

        // The file URL contains the token. It is never logged, and failures are reported without the URL.
        $response = Http::timeout(10)->get('https://api.telegram.org/file/bot'.$token.'/'.$file->file_path);

        return $response->successful() ? $response->body() : null;
    }

    /**
     * Runs one request. Any failure becomes a safe TelegramApiException.
     *
     * @template T
     *
     * @param  Closure(Nutgram): T  $request
     * @return T
     */
    private function call(string $token, Closure $request): mixed
    {
        try {
            return $request($this->clients->make($token));
        } catch (InvalidArgumentException) {
            // Nutgram rejects a token that does not have the right shape before it sends anything.
            throw TelegramApiException::invalidToken();
        } catch (TelegramException $e) {
            // 401 and 404 are how Telegram reports an unknown or revoked token.
            throw in_array($e->getCode(), [401, 404], true)
                ? TelegramApiException::invalidToken()
                : TelegramApiException::unreachable();
        } catch (Throwable) {
            throw TelegramApiException::unreachable();
        }
    }
}
