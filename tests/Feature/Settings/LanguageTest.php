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
