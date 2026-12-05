<?php

use App\Enums\HealthStatus;
use App\Health\HealthCheck;
use App\Health\HealthChecks;
use App\Operations\OperatorSettings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeTelegram;

/**
 * The result of one check from a fresh run of every check.
 */
function healthCheckNamed(string $key): HealthCheck
{
    $check = collect(app(HealthChecks::class)->run())->firstWhere('key', $key);
    assert($check instanceof HealthCheck);

    return $check;
}

it('fails the scheduler when its heartbeat is old, and passes it when the heartbeat is fresh', function () {
    Cache::forever('scheduler:last_run', now()->subMinutes(10)->toIso8601String());

    expect(healthCheckNamed('scheduler')->status)->toBe(HealthStatus::Fail);

    Cache::forever('scheduler:last_run', now()->toIso8601String());

    expect(healthCheckNamed('scheduler')->status)->toBe(HealthStatus::Ok);
});

it('fails the scheduler when it has never run', function () {
    Cache::forget('scheduler:last_run');

    expect(healthCheckNamed('scheduler')->status)->toBe(HealthStatus::Fail);
});

it('warns when no backup has succeeded yet, and fails one that is far too old', function () {
    Cache::forget('backup:last_success');

    expect(healthCheckNamed('backup')->status)->toBe(HealthStatus::Warning);

    Cache::forever('backup:last_success', now()->subHours(60)->toIso8601String());

    expect(healthCheckNamed('backup')->status)->toBe(HealthStatus::Fail);

    Cache::forever('backup:last_success', now()->subHours(2)->toIso8601String());

    expect(healthCheckNamed('backup')->status)->toBe(HealthStatus::Ok);
});

it('fails a bot whose webhook reported an error in the last day, and warns on a long queue', function () {
    Cache::forever('scheduler:last_run', now()->toIso8601String());

    $failing = makeBot(['webhook_last_error' => 'Wrong response from the webhook', 'webhook_last_error_at' => now()]);
    $queued = makeBot(['webhook_pending_updates' => 500]);

    $checks = collect(app(HealthChecks::class)->run());

    expect($checks->firstWhere('key', 'webhook:'.$failing->id)?->status)->toBe(HealthStatus::Fail)
        ->and($checks->firstWhere('key', 'webhook:'.$queued->id)?->status)->toBe(HealthStatus::Warning);
});

it('keeps the results of the last run for the panel', function () {
    Cache::forget(HealthChecks::CACHE_KEY);

    expect(app(HealthChecks::class)->cached())->toBeNull();

    app(HealthChecks::class)->run();

    $cached = app(HealthChecks::class)->cached();
    assert($cached !== null);

    expect($cached)->not->toBeNull()
        ->and($cached['checks'])->not->toBeEmpty()
        ->and($cached['checks'][0])->toBeInstanceOf(HealthCheck::class);
});

it('alerts the owner when a check fails, and names the check', function () {
    $owner = 990301;
    $alertsBot = makeBot();
    app(OperatorSettings::class)->setAlertsBotId($alertsBot->id);
    app(OperatorSettings::class)->setOwnerTelegramId($owner);
    Cache::forget('scheduler:last_run');

    $answer = FakeTelegram::ok([
        'message_id' => 1,
        'date' => 1765000000,
        'chat' => ['id' => $owner, 'type' => 'private', 'first_name' => 'Owner'],
        'text' => 'ok',
    ]);
    $fake = FakeTelegram::install(array_fill(0, 20, $answer));

    expect(Artisan::call('health:check'))->toBe(0);

    expect(collect($fake->sentTexts())->contains(fn (string $text): bool => str_contains($text, 'فشل الفحص')))->toBeTrue();
});
