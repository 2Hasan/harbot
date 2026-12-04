<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;

it('creates the single owner account from the configured values', function () {
    config([
        'admin.name' => 'Owner',
        'admin.email' => 'owner@example.test',
        'admin.password' => 'a-long-test-password',
    ]);

    $pending = $this->artisan('admin:create');
    assert($pending instanceof PendingCommand);
    expect($pending->execute())->toBe(0);

    $user = User::query()->sole();

    expect($user->email)->toBe('owner@example.test')
        ->and(Hash::check('a-long-test-password', $user->password))->toBeTrue();
});

it('refuses to create a second owner account', function () {
    User::factory()->create();

    config([
        'admin.email' => 'second@example.test',
        'admin.password' => 'a-long-test-password',
    ]);

    $pending = $this->artisan('admin:create');
    assert($pending instanceof PendingCommand);
    expect($pending->execute())->not->toBe(0);

    expect(User::query()->count())->toBe(1);
});

it('refuses a password shorter than 12 characters', function () {
    config([
        'admin.email' => 'owner@example.test',
        'admin.password' => 'short',
    ]);

    $pending = $this->artisan('admin:create');
    assert($pending instanceof PendingCommand);
    expect($pending->execute())->not->toBe(0);

    expect(User::query()->count())->toBe(0);
});
