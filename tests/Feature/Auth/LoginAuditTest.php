<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

it('records a login with the owner as the target', function () {
    $user = User::factory()->create();

    Auth::login($user);

    $entry = AuditLog::query()->where('action', 'login')->latest('id')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->target_id)->toBe((string) $user->getKey());
});

it('records a failed login without a target', function () {
    User::factory()->create(['email' => 'owner@example.test']);

    Auth::attempt(['email' => 'owner@example.test', 'password' => 'wrong-password']);

    $entry = AuditLog::query()->where('action', 'login_failed')->latest('id')->first();

    expect($entry)->not->toBeNull()
        ->and($entry->target_id)->toBeNull();
});
