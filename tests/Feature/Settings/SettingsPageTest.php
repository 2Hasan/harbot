<?php

use App\Bots\BotManager;
use App\Filament\Pages\SettingsPage;
use App\Models\AuditLog;
use App\Models\User;
use App\Operations\OperatorSettings;
use App\Settings\AppSettings;
use App\Settings\GeneralSettings;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\FakeTelegram;
use Tests\Support\Updates;

beforeEach(function () {
    $this->actingAs(User::factory()->create(['password' => 'the-current-password']));
});

it('saves the owner id, the default time zone, and the unknown-command reply from the settings page', function () {
    Livewire::test(SettingsPage::class)
        ->callAction('general', data: [
            'owner_telegram_id' => 990001,
            'default_time_zone' => 'Europe/Berlin',
            'unknown_command_reply' => 'اكتب /help لمعرفة الأوامر.',
        ])
        ->assertHasNoActionErrors();

    $general = app(GeneralSettings::class);

    expect(app(OperatorSettings::class)->ownerTelegramId())->toBe(990001)
        ->and($general->defaultTimeZone())->toBe('Europe/Berlin')
        ->and($general->unknownCommandReply())->toBe('اكتب /help لمعرفة الأوامر.');

    expect(AuditLog::query()->where('action', 'settings.changed')->count())->toBeGreaterThanOrEqual(3);
});

it('gives a new bot the default time zone from the settings', function () {
    app(GeneralSettings::class)->setDefaultTimeZone('Europe/Berlin');

    FakeTelegram::install([
        FakeTelegram::ok(FakeTelegram::botInfo(920001, 'harbot_berlin_bot')),
        FakeTelegram::ok(['total_count' => 0, 'photos' => []]),
    ]);

    $bot = app(BotManager::class)->add('920001:AAHtestTokenValue0123456789abcdefgh');

    expect($bot->time_zone)->toBe('Europe/Berlin');
});

it('falls back to the configured time zone when the stored one is not a valid zone', function () {
    app(AppSettings::class)->set(GeneralSettings::DEFAULT_TIME_ZONE, 'Mars/Olympus');

    expect(app(GeneralSettings::class)->defaultTimeZone())->toBe(config('telegram.default_time_zone'));
});

it('answers an unknown command in a private chat with the reply from the settings', function () {
    app(GeneralSettings::class)->setUnknownCommandReply('ما هذا الأمر؟');

    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([
        FakeTelegram::ok(['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']]),
    ]);

    Updates::deliver($bot, [Updates::message(1, $chat, '/nothing')]);

    expect($fake->sentTexts())->toBe(['ما هذا الأمر؟']);
});

it('uses the built-in unknown-command reply again once the custom one is cleared', function () {
    app(GeneralSettings::class)->setUnknownCommandReply('ما هذا الأمر؟');
    app(GeneralSettings::class)->setUnknownCommandReply('   ');

    $bot = makeBot();
    $chat = random_int(100000, 999999);
    $fake = FakeTelegram::install([
        FakeTelegram::ok(['message_id' => 1, 'date' => 1765000000, 'chat' => ['id' => $chat, 'type' => 'private', 'first_name' => 'Ali']]),
    ]);

    Updates::deliver($bot, [Updates::message(1, $chat, '/nothing')]);

    expect(app(GeneralSettings::class)->unknownCommandReply())->toBeNull()
        ->and($fake->sentTexts())->toBe([__('telegram.replies.unknown_command')]);
});

it('changes the name and the email, and audits only the names of the fields that changed', function () {
    Livewire::test(SettingsPage::class)
        ->callAction('account', data: ['name' => 'هيثم', 'email' => 'owner.new@example.test'])
        ->assertHasNoActionErrors();

    $user = User::query()->sole();

    expect($user->name)->toBe('هيثم')
        ->and($user->email)->toBe('owner.new@example.test');

    $audit = AuditLog::query()->where('action', 'account.updated')->firstOrFail();

    expect(data_get($audit->changes, 'fields'))->toEqualCanonicalizing(['name', 'email']);
});

it('refuses a password change without the current password', function () {
    Livewire::test(SettingsPage::class)
        ->callAction('password', data: [
            'current_password' => 'not-the-password',
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])
        ->assertHasActionErrors(['current_password']);

    expect(Hash::check('the-current-password', User::query()->sole()->password))->toBeTrue();
});

it('changes the password when the current one is given and the new one is confirmed', function () {
    Livewire::test(SettingsPage::class)
        ->callAction('password', data: [
            'current_password' => 'the-current-password',
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])
        ->assertHasNoActionErrors();

    expect(Hash::check('a-brand-new-password', User::query()->sole()->password))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'account.password_changed')->exists())->toBeTrue();
});

it('shows that two-factor sign-in is off, with the place to set it up', function () {
    Livewire::test(SettingsPage::class)
        ->assertSuccessful()
        ->assertSee(__('settings.two_factor.off'))
        ->assertSee(__('settings.two_factor.manage'));
});

it('shows that two-factor sign-in is on once an authenticator is set up', function () {
    // The signed-in user is read once per request, so the secret is set on the user that is acting.
    $owner = User::query()->sole();
    $owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    $this->actingAs($owner);

    Livewire::test(SettingsPage::class)
        ->assertSee(__('settings.two_factor.on'));
});
