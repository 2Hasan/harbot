<?php

namespace Tests\Support;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Answers Telegram Bot API calls from a queue and records what the application sent. No network is used.
 *
 * The real Nutgram client runs on top of it, so the request shapes are tested as they go out.
 */
final class FakeTelegram
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /**
     * @param  list<Response|\Throwable>  $responses  Answered in order, one per request. A Throwable is raised instead, as a lost connection.
     */
    public static function install(array $responses = []): self
    {
        $fake = new self;

        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::mapRequest(function (RequestInterface $request) use ($fake): RequestInterface {
            $fake->requests[] = $request;

            return $request;
        }));

        config(['telegram.client_options.handler' => $stack]);

        return $fake;
    }

    public static function ok(mixed $result): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['ok' => true, 'result' => $result], JSON_THROW_ON_ERROR));
    }

    public static function error(int $code, string $description): Response
    {
        return new Response($code, ['Content-Type' => 'application/json'], json_encode([
            'ok' => false,
            'error_code' => $code,
            'description' => $description,
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * A flood-control refusal, as Telegram sends it: 429 with the number of seconds to wait.
     */
    public static function tooManyRequests(int $retryAfter): Response
    {
        return new Response(429, ['Content-Type' => 'application/json'], json_encode([
            'ok' => false,
            'error_code' => 429,
            'description' => 'Too Many Requests: retry after '.$retryAfter,
            'parameters' => ['retry_after' => $retryAfter],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public static function botInfo(int $id, string $username, string $firstName = 'Harbot Test'): array
    {
        // Every field Nutgram requires on BotFullInfo. A missing one fails the hydration of the whole response.
        return [
            'id' => $id,
            'is_bot' => true,
            'first_name' => $firstName,
            'username' => $username,
            'can_join_groups' => true,
            'can_read_all_group_messages' => false,
            'supports_inline_queries' => false,
            'supports_guest_queries' => false,
            'needs_inline_query_location' => false,
            'can_connect_to_business' => false,
            'has_main_web_app' => false,
            'has_topics_enabled' => false,
            'allows_users_to_create_topics' => false,
            'has_topic_sidebar' => false,
            'can_manage_bots' => false,
            'supports_join_request_queries' => false,
        ];
    }

    /**
     * The Telegram method names called so far, in order (for example "getMe" or "setWebhook").
     *
     * @return list<string>
     */
    public function methods(): array
    {
        return array_map(
            fn (RequestInterface $request): string => basename($request->getUri()->getPath()),
            $this->requests,
        );
    }

    /**
     * The bodies of every call to one Telegram method, in order.
     *
     * @return list<string>
     */
    public function bodiesOf(string $method): array
    {
        $bodies = [];

        foreach ($this->requests as $request) {
            if (basename($request->getUri()->getPath()) !== $method) {
                continue;
            }

            $body = (string) $request->getBody();
            $request->getBody()->rewind();
            $bodies[] = $body;
        }

        return $bodies;
    }

    /**
     * The text of every sendMessage call, in order.
     *
     * @return list<string>
     */
    public function sentTexts(): array
    {
        $texts = [];

        foreach ($this->bodiesOf('sendMessage') as $body) {
            $decoded = json_decode($body, true);

            if (is_array($decoded) && isset($decoded['text']) && is_string($decoded['text'])) {
                $texts[] = $decoded['text'];
            }
        }

        return $texts;
    }
}
