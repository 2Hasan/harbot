<?php

use App\Audit\AuditLogger;
use App\Models\AuditLog;
use App\Models\User;

it('records an entry with the action and the target', function () {
    $user = User::factory()->create();

    $entry = app(AuditLogger::class)->record('test.action', $user, ['before' => 'a', 'after' => 'b']);

    expect($entry->action)->toBe('test.action')
        ->and($entry->target_type)->toBe($user->getMorphClass())
        ->and($entry->target_id)->toBe((string) $user->getKey())
        ->and($entry->changes)->toBe(['before' => 'a', 'after' => 'b']);
});

it('masks values whose keys look like secrets', function () {
    $entry = app(AuditLogger::class)->record('test.secret', null, [
        'password' => 'hunter2',
        'bot_token' => '123:abc',
        'nested' => ['api_key' => 'k', 'label' => 'visible'],
    ]);

    expect($entry->changes['password'])->toBe('••••')
        ->and($entry->changes['bot_token'])->toBe('••••')
        ->and($entry->changes['nested']['api_key'])->toBe('••••')
        ->and($entry->changes['nested']['label'])->toBe('visible');
});

it('cannot update or delete an entry', function () {
    $entry = app(AuditLogger::class)->record('test.readonly');

    expect(fn () => $entry->update(['action' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(AuditLog::query()->whereKey($entry->id)->exists())->toBeTrue();
});
