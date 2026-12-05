<?php

declare(strict_types=1);

namespace App\Telegram\Outgoing;

use App\Conversations\ConversationLedger;
use App\Conversations\OutgoingRecorder;
use App\Enums\MessageSource;
use App\Models\Bot;
use App\Telegram\Redact;
use GuzzleHttp\Exception\ResponseException;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * The outgoing capture point (D-016). A Guzzle middleware on the bot's client records every successful send and edit,
 * and marks a user as having blocked the bot when Telegram answers a send with 403.
 *
 * Capturing never changes the outcome of the send. A failure to record is logged without the token and the send still returns.
 */
final class CaptureOutgoing
{
    private const BLOCKED = 'bot was blocked by the user';

    public function __construct(
        private readonly Bot $bot,
        private readonly OutgoingRecorder $recorder,
        private readonly ConversationLedger $ledger,
    ) {}

    public function __invoke(callable $handler): callable
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            $method = basename($request->getUri()->getPath());

            /** @var PromiseInterface $promise */
            $promise = $handler($request, $options);

            if (! self::captures($method)) {
                return $promise;
            }

            // The source is read now, when the send starts, not when the answer comes back.
            $source = OutgoingSource::current();
            $sent = $this->sentFields($request);

            return $promise->then(
                fn (ResponseInterface $response): ResponseInterface => $this->recordResponse($method, $sent, $response, $source),
                fn (Throwable $reason): never => $this->refused($reason, $sent),
            );
        };
    }

    private static function captures(string $method): bool
    {
        return str_starts_with($method, 'send') || str_starts_with($method, 'edit');
    }

    /**
     * The JSON fields of the request, or an empty list when the body is not JSON (a file upload, for example).
     *
     * @return array<string, mixed>
     */
    private function sentFields(RequestInterface $request): array
    {
        try {
            $body = (string) $request->getBody();
            $request->getBody()->rewind();

            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $sent
     */
    private function recordResponse(string $method, array $sent, ResponseInterface $response, MessageSource $source): ResponseInterface
    {
        try {
            $raw = (string) $response->getBody();
            $response->getBody()->rewind();

            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

            if (is_array($decoded) && ($decoded['ok'] ?? false) === true && is_array($decoded['result'] ?? null)) {
                $this->recorder->record($this->bot, $method, $sent, $decoded['result'], $source);
            }
        } catch (Throwable $e) {
            Log::warning('Could not record an outgoing message.', [
                'bot_id' => $this->bot->id,
                'method' => $method,
                'error' => Redact::token($e->getMessage(), $this->bot->token),
            ]);
        }

        return $response;
    }

    /**
     * A 403 that says the user blocked the bot marks the user. Any other failure passes on unchanged.
     *
     * @param  array<string, mixed>  $sent
     */
    private function refused(Throwable $reason, array $sent): never
    {
        $response = $reason instanceof ResponseException ? $reason->getResponse() : null;

        if ($response !== null && $response->getStatusCode() === 403 && is_int($sent['chat_id'] ?? null)) {
            try {
                $body = (string) $response->getBody();

                if (str_contains($body, self::BLOCKED)) {
                    $this->ledger->blocked($this->bot, $sent['chat_id']);
                }
            } catch (Throwable $e) {
                Log::warning('Could not mark a blocked user.', [
                    'bot_id' => $this->bot->id,
                    'error' => Redact::token($e->getMessage(), $this->bot->token),
                ]);
            }
        }

        throw $reason;
    }
}
