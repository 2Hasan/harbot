<?php

declare(strict_types=1);

namespace App\Simulator;

use App\Models\Bot;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Stands in for Telegram's API during a simulated turn (§9). It answers each call the way Telegram would, and keeps what was asked,
 * so nothing reaches Telegram or a real chat.
 */
final class SimulatedTelegram
{
    /** @var list<array{method: string, params: array<string, mixed>, result: mixed}> */
    private array $calls = [];

    private int $messageId = 0;

    public function __construct(private readonly Bot $bot) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        $method = basename($request->getUri()->getPath());
        $params = $this->paramsOf($request);
        $result = $this->resultFor($method, $params);

        $this->calls[] = ['method' => $method, 'params' => $params, 'result' => $result];

        return Create::promiseFor(new Response(
            200,
            ['Content-Type' => 'application/json'],
            json_encode(['ok' => true, 'result' => $result], JSON_THROW_ON_ERROR),
        ));
    }

    /**
     * Every call made so far, in order.
     *
     * @return list<array{method: string, params: array<string, mixed>, result: mixed}>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    /**
     * @return array<string, mixed>
     */
    private function paramsOf(RequestInterface $request): array
    {
        $body = (string) $request->getBody();
        $request->getBody()->rewind();

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function resultFor(string $method, array $params): mixed
    {
        return match ($method) {
            'sendMessage', 'editMessageText' => $this->message($params, is_string($params['text'] ?? null) ? $params['text'] : ''),
            'sendPhoto' => $this->message($params, is_string($params['caption'] ?? null) ? $params['caption'] : '', photo: true),
            'getMe' => [
                'id' => $this->bot->telegram_id,
                'is_bot' => true,
                'first_name' => $this->bot->name,
                'username' => $this->bot->username,
                'can_join_groups' => true,
                'can_read_all_group_messages' => false,
                'supports_inline_queries' => false,
            ],
            default => true,
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function message(array $params, string $text, bool $photo = false): array
    {
        $chatId = is_numeric($params['chat_id'] ?? null) ? (int) $params['chat_id'] : Simulator::USER_ID;

        $message = [
            'message_id' => ++$this->messageId,
            'date' => now()->timestamp,
            'chat' => ['id' => $chatId, 'type' => 'private', 'first_name' => Simulator::USER_NAME],
            'text' => $text,
        ];

        if ($photo) {
            $message['photo'] = [['file_id' => 'simulated-photo', 'file_unique_id' => 'simulated', 'width' => 1, 'height' => 1]];
        }

        return $message;
    }
}
