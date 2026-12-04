<?php

use App\Enums\BotStatus;
use Illuminate\Testing\PendingCommand;
use Tests\Support\FakeTelegram;

it('sets the commands and the webhook again for active bots only', function () {
    makeBot(['status' => BotStatus::Active]);
    makeBot(['status' => BotStatus::Paused]);

    $fake = FakeTelegram::install([
        FakeTelegram::ok(true),
        FakeTelegram::ok(true),
    ]);

    $pending = $this->artisan('bot:sync');
    assert($pending instanceof PendingCommand);
    expect($pending->execute())->toBe(0);

    expect($fake->methods())->toBe(['setMyCommands', 'setWebhook']);
});

it('fails with a message when Telegram refuses a bot', function () {
    makeBot(['status' => BotStatus::Active]);

    FakeTelegram::install([FakeTelegram::error(401, 'Unauthorized')]);

    $pending = $this->artisan('bot:sync');
    assert($pending instanceof PendingCommand);
    expect($pending->execute())->not->toBe(0);
});
