<?php

use App\Filament\Pages\SettingsPage;
use App\Models\User;
use App\Settings\GeneralSettings;
use Livewire\Livewire;

it('uses the configured language until the owner chooses one', function () {
    // phpunit.xml pins the test environment to Arabic, so Arabic is the configured language here.
    expect(app(GeneralSettings::class)->locale())->toBe('ar');
});

it('switches the panel language from the settings page', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(SettingsPage::class)
        ->callAction('general', data: [
            'locale' => 'en',
            'default_time_zone' => 'UTC',
        ])
        ->assertHasNoActionErrors();

    expect(app(GeneralSettings::class)->locale())->toBe('en');

    $this->get('/'.config()->string('panel.path').'/login');

    expect(app()->getLocale())->toBe('en');
});

it('refuses a language that is not supported', function () {
    expect(fn () => app(GeneralSettings::class)->setLocale('fr'))->toThrow(InvalidArgumentException::class);
});

it('shows the validation messages in Arabic when the interface is Arabic', function () {
    app(GeneralSettings::class)->setLocale('ar');

    $this->post('/install', [
        'locale' => 'ar',
        'time_zone' => 'UTC',
        'name' => '',
        'email' => 'owner@example.test',
        'password' => 'a-long-test-password',
        'password_confirmation' => 'a-long-test-password',
    ])->assertSessionHasErrors(['name' => 'الحقل الاسم مطلوب.']);
});

it('shows the validation messages in English when the interface is English', function () {
    app(GeneralSettings::class)->setLocale('en');

    $this->post('/install', [
        'locale' => 'en',
        'time_zone' => 'UTC',
        'name' => '',
        'email' => 'owner@example.test',
        'password' => 'a-long-test-password',
        'password_confirmation' => 'a-long-test-password',
    ])->assertSessionHasErrors(['name' => 'The name field is required.']);
});
