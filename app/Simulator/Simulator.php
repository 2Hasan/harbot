<?php

declare(strict_types=1);

namespace App\Simulator;

use App\Models\Bot;
use App\Plugins\PluginNutgram;
use App\Telegram\BotRuntime;
use App\Telegram\QueuedUpdate;
use App\Telegram\Redact;
use App\Telegram\Updates\UpdateTrace;
use GuzzleHttp\HandlerStack;
use Illuminate\Support\Facades\Cache;
use SergiX44\Nutgram\Configuration;
use Throwable;

/**
 * The bot simulator (§9). A message or a button press goes through the bot's real pipeline and plugins, and the replies come back
 * here instead of Telegram. Nothing is recorded: no user, no conversation, no statistic, and no update log entry.
 */
final class Simulator
{
    /** A made-up Telegram id for the simulator's tester. It is never stored. */
    public const USER_ID = 900000001;

    public const USER_NAME = 'Tester';

    public function __construct(private readonly BotRuntime $runtime) {}

    public function send(Bot $bot, string $text): SimulatedTurn
    {
        return $this->run($bot, $this->messageUpdate($text));
    }

    public function press(Bot $bot, string $data, int $messageId): SimulatedTurn
    {
        return $this->run($bot, $this->callbackUpdate($data, $messageId));
    }

    /**
     * @param  array<string, mixed>  $update
     */
    private function run(Bot $bot, array $update): SimulatedTurn
    {
        $transport = new SimulatedTelegram($bot);
        $client = new PluginNutgram($bot->token, new Configuration(
            botName: $bot->username,
            clientTimeout: 10,
            clientOptions: ['handler' => HandlerStack::create($transport)],
            cache: Cache::store(),
        ));

        $nutgram = $this->runtime->makeWith($bot, $client);
        $nutgram->asSimulation();

        $trace = app(UpdateTrace::class);
        $trace->reset();
        $started = hrtime(true);

        try {
            $nutgram->setRunningMode(new QueuedUpdate($update));
            $nutgram->run();
        } catch (Throwable $e) {
            $trace->failedIn(null, $e);
        }

        $error = $trace->error;

        return new SimulatedTurn(
            incoming: $this->incomingOf($update),
            replies: $this->replies($transport),
            notices: $this->notices($transport),
            plugin: $trace->plugin,
            result: $trace->result->value,
            note: $trace->note,
            durationMs: (int) round((hrtime(true) - $started) / 1_000_000),
            error: $error === null ? null : [
                'class' => $error::class,
                'message' => Redact::token($error->getMessage(), $bot->token),
                'trace' => Redact::token($error->getTraceAsString(), $bot->token),
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function messageUpdate(string $text): array
    {
        $entities = str_starts_with($text, '/')
            ? [['type' => 'bot_command', 'offset' => 0, 'length' => strlen(explode(' ', $text, 2)[0])]]
            : [];

        return [
            'update_id' => random_int(1, 2_000_000_000),
            'message' => [
                'message_id' => random_int(1, 2_000_000_000),
                'date' => now()->timestamp,
                'chat' => $this->chat(),
                'from' => $this->user(),
                'text' => $text,
                'entities' => $entities,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function callbackUpdate(string $data, int $messageId): array
    {
        return [
            'update_id' => random_int(1, 2_000_000_000),
            'callback_query' => [
                'id' => (string) random_int(1, 2_000_000_000),
                'from' => $this->user(),
                'chat_instance' => 'simulator',
                'data' => $data,
                'message' => [
                    'message_id' => $messageId,
                    'date' => now()->timestamp,
                    'chat' => $this->chat(),
                    'text' => '',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function chat(): array
    {
        return ['id' => self::USER_ID, 'type' => 'private', 'first_name' => self::USER_NAME];
    }

    /**
     * @return array<string, mixed>
     */
    private function user(): array
    {
        return ['id' => self::USER_ID, 'is_bot' => false, 'first_name' => self::USER_NAME];
    }

    /**
     * @param  array<string, mixed>  $update
     */
    private function incomingOf(array $update): string
    {
        if (isset($update['callback_query']) && is_array($update['callback_query'])) {
            $data = $update['callback_query']['data'] ?? null;

            return __('simulator.button', ['data' => is_string($data) ? $data : '']);
        }

        return is_array($update['message'] ?? null) && is_string($update['message']['text'] ?? null)
            ? $update['message']['text']
            : '';
    }

    /**
     * @return list<array{message_id: int, text: string, photo: bool, edited: bool, buttons: list<array{text: string, data: ?string, url: ?string}>}>
     */
    private function replies(SimulatedTelegram $transport): array
    {
        $replies = [];

        foreach ($transport->calls() as $call) {
            if (! in_array($call['method'], ['sendMessage', 'sendPhoto', 'editMessageText'], true)) {
                continue;
            }

            $result = is_array($call['result']) ? $call['result'] : [];

            $replies[] = [
                'message_id' => is_int($result['message_id'] ?? null) ? $result['message_id'] : 0,
                'text' => $this->textOf($call['params']),
                'photo' => $call['method'] === 'sendPhoto',
                'edited' => $call['method'] === 'editMessageText',
                'buttons' => $this->buttonsOf($call['params']),
            ];
        }

        return $replies;
    }

    /**
     * @return list<string>
     */
    private function notices(SimulatedTelegram $transport): array
    {
        $notices = [];

        foreach ($transport->calls() as $call) {
            if ($call['method'] === 'answerCallbackQuery' && is_string($call['params']['text'] ?? null)) {
                $notices[] = $call['params']['text'];
            }
        }

        return $notices;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function textOf(array $params): string
    {
        $text = $params['text'] ?? $params['caption'] ?? '';

        return is_string($text) ? $text : '';
    }

    /**
     * The inline buttons of a message, one per row as they are shown.
     *
     * @param  array<string, mixed>  $params
     * @return list<array{text: string, data: ?string, url: ?string}>
     */
    private function buttonsOf(array $params): array
    {
        $markup = $params['reply_markup'] ?? null;
        $rows = is_array($markup) && is_array($markup['inline_keyboard'] ?? null) ? $markup['inline_keyboard'] : [];
        $buttons = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            foreach ($row as $button) {
                if (! is_array($button)) {
                    continue;
                }

                $buttons[] = [
                    'text' => is_string($button['text'] ?? null) ? $button['text'] : '',
                    'data' => is_string($button['callback_data'] ?? null) ? $button['callback_data'] : null,
                    'url' => is_string($button['url'] ?? null) ? $button['url'] : null,
                ];
            }
        }

        return $buttons;
    }
}
