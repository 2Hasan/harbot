<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;

it('creates the single owner account from the answers typed in the terminal', function () {
    $pending = $this->artisan('admin:create');
    assert($pending instanceof PendingCommand);

    $pending
        ->expectsQuestion('Owner name', 'Owner')
        ->expectsQuestion('Owner email', 'owner@example.test')
        ->expectsQuestion('Password (at least 12 characters)', 'a-long-test-password')
        ->expectsQuestion('Confirm password', 'a-long-test-password')
        ->expectsOutputToContain('Owner account created.');

    expect($pending->execute())->toBe(0);

    $user = User::query()->sole();

    expect($user->email)->toBe('owner@example.test')
        ->and(Hash::check('a-long-test-password', $user->password))->toBeTrue();
});

it('refuses to create a second owner account', function () {
    User::factory()->create();

    $pending = $this->artisan('admin:create');
    assert($pending instanceof PendingCommand);

    expect($pending->execute())->toBe(1);

    expect(User::query()->count())->toBe(1);
});

it('refuses a password shorter than 12 characters', function () {
    $pending = $this->artisan('admin:create');
    assert($pending instanceof PendingCommand);

    $pending
        ->expectsQuestion('Owner name', 'Owner')
        ->expectsQuestion('Owner email', 'owner@example.test')
        ->expectsQuestion('Password (at least 12 characters)', 'short')
        ->expectsQuestion('Confirm password', 'short');

    expect($pending->execute())->toBe(1);

    expect(User::query()->count())->toBe(0);
});

it('refuses when the two passwords do not match', function () {
    $pending = $this->artisan('admin:create');
    assert($pending instanceof PendingCommand);

    $pending
        ->expectsQuestion('Owner name', 'Owner')
        ->expectsQuestion('Owner email', 'owner@example.test')
        ->expectsQuestion('Password (at least 12 characters)', 'a-long-test-password')
        ->expectsQuestion('Confirm password', 'a-different-password');

    expect($pending->execute())->toBe(1);

    expect(User::query()->count())->toBe(0);
});
