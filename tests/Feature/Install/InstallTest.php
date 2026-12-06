<?php

use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Support\Facades\Hash;

it('sends every page to the installer until an owner account exists', function () {
    $this->get('/'.config()->string('panel.path').'/login')->assertRedirect('/install');
    $this->get('/')->assertRedirect('/install');
});

it('keeps the health check and the installer open before an owner exists', function () {
    $this->get('/up')->assertOk();
    $this->get('/install')->assertOk()->assertSee(__('install.title'));
});

it('creates the owner account and saves the language and the time zone', function () {
    $this->post('/install', [
        'locale' => 'en',
        'time_zone' => 'Europe/Berlin',
        'name' => 'Owner',
        'email' => 'owner@example.test',
        'password' => 'a-long-test-password',
        'password_confirmation' => 'a-long-test-password',
    ])->assertRedirect('/'.config()->string('panel.path'));

    $owner = User::query()->sole();

    expect($owner->email)->toBe('owner@example.test')
        ->and(Hash::check('a-long-test-password', $owner->password))->toBeTrue();

    $general = app(GeneralSettings::class);

    expect($general->locale())->toBe('en')
        ->and($general->defaultTimeZone())->toBe('Europe/Berlin');
});

it('leads to the panel once an owner exists, and refuses a second install', function () {
    User::factory()->create(['email' => 'first@example.test']);

    $this->get('/install')->assertRedirect('/'.config()->string('panel.path'));

    $this->post('/install', [
        'locale' => 'en',
        'time_zone' => 'UTC',
        'name' => 'Second',
        'email' => 'second@example.test',
        'password' => 'a-long-test-password',
        'password_confirmation' => 'a-long-test-password',
    ])->assertRedirect('/'.config()->string('panel.path'));

    expect(User::query()->count())->toBe(1)
        ->and(User::query()->sole()->email)->toBe('first@example.test');
});

it('checks the form before it creates anything', function () {
    $this->post('/install', [
        'locale' => 'fr',
        'time_zone' => 'Mars/Olympus',
        'name' => '',
        'email' => 'not-an-email',
        'password' => 'short',
        'password_confirmation' => 'different',
    ])->assertSessionHasErrors(['locale', 'time_zone', 'name', 'email', 'password']);

    expect(User::query()->count())->toBe(0);
});
