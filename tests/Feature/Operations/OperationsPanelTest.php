<?php

use App\Enums\AlertType;
use App\Filament\Pages\AlertSettingsPage;
use App\Filament\Resources\Bots\Pages\ViewBot;
use App\Models\User;
use App\Operations\OperatorSettings;
use Livewire\Livewire;
use Tests\Support\FakeTelegram;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('saves the alerts bot and the kinds of alert, and leaves the owner id that the settings page holds', function () {
    $bot = makeBot();
    app(OperatorSettings::class)->setOwnerTelegramId(990001);

    $data = ['alerts_bot_id' => $bot->id];

    foreach (AlertType::cases() as $type) {
        $data['type_'.$type->value] = $type !== AlertType::Backup;
    }

    Livewire::test(AlertSettingsPage::class)
        ->callAction('edit', data: $data)
        ->assertHasNoActionErrors();

    $operator = app(OperatorSettings::class);

    expect($operator->alertsBot()?->id)->toBe($bot->id)
        ->and($operator->ownerTelegramId())->toBe(990001)
        ->and($operator->alertTypeEnabled(AlertType::Backup))->toBeFalse()
        ->and($operator->alertTypeEnabled(AlertType::Webhook))->toBeTrue();
});

it('sends a test alert from the settings page', function () {
    $owner = 990002;
    $bot = makeBot();
    app(OperatorSettings::class)->setAlertsBotId($bot->id);
    app(OperatorSettings::class)->setOwnerTelegramId($owner);

    $fake = FakeTelegram::install([alertsSent($owner, 1)]);

    Livewire::test(AlertSettingsPage::class)
        ->callAction('test')
        ->assertHasNoActionErrors();

    expect($fake->sentTexts())->toBe([__('operations.alerts.test')]);
});

it('turns maintenance on from the bot page with a message, and off again', function () {
    $bot = makeBot();

    Livewire::test(ViewBot::class, ['record' => $bot->getKey()])
        ->callAction('maintenance_start', data: ['message' => 'نعود قريبًا'])
        ->assertHasNoActionErrors();

    $bot->refresh();

    expect($bot->in_maintenance)->toBeTrue()
        ->and($bot->maintenance_message)->toBe('نعود قريبًا');

    Livewire::test(ViewBot::class, ['record' => $bot->getKey()])
        ->callAction('maintenance_stop')
        ->assertHasNoActionErrors();

    expect($bot->refresh()->in_maintenance)->toBeFalse();
});

it('sets the flood limit and cooldown from the bot page', function () {
    $bot = makeBot();

    Livewire::test(ViewBot::class, ['record' => $bot->getKey()])
        ->callAction('limits', data: ['limit' => 5, 'cooldown' => 120])
        ->assertHasNoActionErrors();

    expect($bot->refresh()->flood_limit)->toBe(5)
        ->and($bot->flood_cooldown)->toBe(120);
});
