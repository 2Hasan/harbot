<?php

use App\Filament\Resources\Bots\Pages\BotSimulator;
use App\Models\BotUser;
use App\Models\Chat;
use App\Models\Message;
use App\Models\TelegramUser;
use App\Models\UpdateLog;
use App\Models\User;
use App\Simulator\Simulator;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('answers a command through the bot\'s own plugins, and names the plugin that handled it', function () {
    usePlugins(['example']);
    $bot = makeBot();
    enablePlugin($bot, 'example');

    $turn = app(Simulator::class)->send($bot, '/ping');

    expect($turn->plugin)->toBe('example')
        ->and($turn->result)->toBe('handled')
        ->and($turn->replies)->not->toBeEmpty()
        ->and($turn->replies[0]['text'])->toBe('pong');
});

it('records nothing: no user, no conversation, no message, and no update log entry', function () {
    usePlugins(['example']);
    $bot = makeBot();
    enablePlugin($bot, 'example');

    app(Simulator::class)->send($bot, '/ping');

    expect(TelegramUser::query()->count())->toBe(0)
        ->and(BotUser::query()->count())->toBe(0)
        ->and(Chat::query()->count())->toBe(0)
        ->and(Message::query()->count())->toBe(0)
        ->and(UpdateLog::query()->count())->toBe(0);
});

it('answers a button press as the button\'s plugin does', function () {
    usePlugins(['example']);
    $bot = makeBot();
    enablePlugin($bot, 'example');

    $turn = app(Simulator::class)->send($bot, '/button');
    $button = $turn->replies[0]['buttons'][0] ?? null;

    expect($button)->not->toBeNull();
    assert(is_array($button));

    $pressed = app(Simulator::class)->press($bot, (string) $button['data'], $turn->replies[0]['message_id']);

    expect($pressed->incoming)->toStartWith('زر: ')
        ->and($pressed->plugin)->toBe('example');
});

it('shows a failed turn with its error and its stack trace', function () {
    usePlugins(['ftboom']);
    $bot = makeBot();
    enablePlugin($bot, 'ftboom', freeText: true);

    $turn = app(Simulator::class)->send($bot, 'مرحبا');

    assert(is_array($turn->error));

    expect($turn->result)->toBe('failed')
        ->and($turn->error['class'])->toBe(RuntimeException::class)
        ->and($turn->error['message'])->toBe('boom')
        ->and($turn->error['trace'])->not->toBe('');
});

it('sends a message through the simulator page and shows the reply in the transcript', function () {
    usePlugins(['example']);
    $bot = makeBot();
    enablePlugin($bot, 'example');

    Livewire::test(BotSimulator::class, ['record' => $bot->getKey()])
        ->set('message', '/ping')
        ->call('send')
        ->assertSet('message', '')
        ->assertCount('transcript', 1);
});
