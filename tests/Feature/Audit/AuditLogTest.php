<?php

use App\Audit\AuditLogger;
use App\Models\AuditLog;
use App\Models\User;

it('records an entry with the action and the target', function () {
    $user = User::factory()->create();

    $entry = app(AuditLogger::class)->record('test.action', $user, ['before' => 'a', 'after' => 'b']);

    expect($entry->action)->toBe('test.action')
        ->and($entry->target_type)->toBe($user->getMorphClass())
        ->and($entry->target_id)->toEqual($user->getKey())
        ->and($entry->changes)->toBe(['before' => 'a', 'after' => 'b']);
});

it('masks values whose keys look like secrets', function () {
    $entry = app(AuditLogger::class)->record('test.secret', null, [
        'password' => 'hunter2',
        'bot_token' => '123:abc',
        'nested' => ['api_key' => 'k', 'label' => 'visible'],
    ]);

    expect($entry->changes)->toMatchArray([
        'password' => '••••',
        'bot_token' => '••••',
        'nested' => ['api_key' => '••••', 'label' => 'visible'],
    ]);
});

it('cannot update or delete an entry', function () {
    $entry = app(AuditLogger::class)->record('test.readonly');

    expect(fn () => $entry->update(['action' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(AuditLog::query()->whereKey($entry->id)->exists())->toBeTrue();
});
