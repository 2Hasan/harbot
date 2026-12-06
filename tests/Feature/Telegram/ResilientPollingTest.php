<?php

use App\Telegram\BotClientFactory;
use App\Telegram\ResilientPolling;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Exceptions\TelegramException;
use Tests\Support\FakeTelegram;

const POLLING_TOKEN = '777001:AAHtestTokenValue0123456789abcdefgh';

/**
 * A text message as Telegram delivers it inside getUpdates.
 *
 * @return array<string, mixed>
 */
function pollingUpdate(int $updateId, string $text): array
{
    return [
        'update_id' => $updateId,
        'message' => [
            'message_id' => $updateId,
            'date' => 1767000000,
            'chat' => ['id' => 42, 'type' => 'private', 'first_name' => 'Owner'],
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Owner'],
            'text' => $text,
        ],
    ];
}

/**
 * A bare client on the fake transport. Its text handler records every message it sees, in order, and fails on "boom".
 *
 * @param  list<string>  $seen
 */
function pollingClient(array &$seen): Nutgram
{
    $client = app(BotClientFactory::class)->make(POLLING_TOKEN, 'harbot_test_bot');

    $client->onMessage(function (Nutgram $bot) use (&$seen): void {
        $text = (string) $bot->message()?->text;

        if ($text === 'boom') {
            throw new RuntimeException('handler failed');
        }

        $seen[] = $text;
    });

    return $client;
}

/**
 * The offset sent with each getUpdates call, or null when the call sent none.
 *
 * @return list<int|null>
 */
function sentOffsets(FakeTelegram $fake): array
{
    return array_map(function (string $body): ?int {
        $decoded = json_decode($body, true);
        $offset = is_array($decoded) ? ($decoded['offset'] ?? null) : null;

        return is_int($offset) ? $offset : null;
    }, $fake->bodiesOf('getUpdates'));
}

it('handles each update once, in order, and asks for the id after the last one', function () {
    $fake = FakeTelegram::install([
        FakeTelegram::ok([pollingUpdate(10, 'first'), pollingUpdate(11, 'second')]),
        FakeTelegram::ok([pollingUpdate(12, 'third')]),
        FakeTelegram::ok([]),
    ]);

    $seen = [];
    $client = pollingClient($seen);
    $reports = [];
    $pauses = [];
    $polling = new ResilientPolling(
        report: function (string $line) use (&$reports): void {
            $reports[] = $line;
        },
        pause: function (int $seconds) use (&$pauses): void {
            $pauses[] = $seconds;
        },
    );

    $polling->pollOnce($client);
    $polling->pollOnce($client);
    $polling->pollOnce($client);

    expect($seen)->toBe(['first', 'second', 'third'])
        ->and(sentOffsets($fake))->toBe([null, 12, 13])
        ->and($reports)->toBe([])
        ->and($pauses)->toBe([]);
});

it('waits for the time Telegram asks and then asks again for the same updates after a flood-control refusal', function () {
    $fake = FakeTelegram::install([
        FakeTelegram::tooManyRequests(7),
        FakeTelegram::ok([pollingUpdate(10, 'first')]),
    ]);

    $seen = [];
    $client = pollingClient($seen);
    $reports = [];
    $pauses = [];
    $polling = new ResilientPolling(
        report: function (string $line) use (&$reports): void {
            $reports[] = $line;
        },
        pause: function (int $seconds) use (&$pauses): void {
            $pauses[] = $seconds;
        },
    );

    $polling->pollOnce($client);
    $polling->pollOnce($client);

    expect($pauses)->toBe([7])
        ->and($reports)->toBe(['Telegram asked to wait 7 seconds before the next request.'])
        ->and(sentOffsets($fake))->toBe([null, null])
        ->and($seen)->toBe(['first']);
});

it('waits and then asks again for the same updates after a lost connection', function () {
    $fake = FakeTelegram::install([
        new ConnectException('cURL error 28: Operation timed out', new Request('POST', 'https://api.telegram.org/getUpdates')),
        FakeTelegram::ok([pollingUpdate(10, 'first')]),
    ]);

    $seen = [];
    $client = pollingClient($seen);
    $reports = [];
    $pauses = [];
    $polling = new ResilientPolling(
        report: function (string $line) use (&$reports): void {
            $reports[] = $line;
        },
        pause: function (int $seconds) use (&$pauses): void {
            $pauses[] = $seconds;
        },
    );

    $polling->pollOnce($client);
    $polling->pollOnce($client);

    expect($pauses)->toBe([3])
        ->and($reports)->toHaveCount(1)
        ->and($reports[0])->toStartWith('Network error, asking again in 3 seconds:')
        ->and($seen)->toBe(['first'])
        ->and(sentOffsets($fake))->toBe([null, null]);
});

it('stops on any other Telegram error, so a revoked token is still reported', function () {
    FakeTelegram::install([
        FakeTelegram::error(401, 'Unauthorized'),
    ]);

    $seen = [];
    $client = pollingClient($seen);
    $polling = new ResilientPolling(
        report: function (string $line): void {},
        pause: function (int $seconds): void {},
    );

    expect(fn () => $polling->pollOnce($client))->toThrow(TelegramException::class);
});

it('reports a failing handler and still handles the next update', function () {
    FakeTelegram::install([
        FakeTelegram::ok([pollingUpdate(10, 'boom'), pollingUpdate(11, 'fine')]),
    ]);

    $seen = [];
    $client = pollingClient($seen);
    $reports = [];
    $polling = new ResilientPolling(
        report: function (string $line) use (&$reports): void {
            $reports[] = $line;
        },
        pause: function (int $seconds): void {},
    );

    $polling->pollOnce($client);

    expect($seen)->toBe(['fine'])
        ->and($reports)->toHaveCount(1)
        ->and($reports[0])->toStartWith('Update 10 failed: RuntimeException: handler failed');
});
