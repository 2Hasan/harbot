<?php

use App\Enums\BotStatus;
use App\Jobs\RunPluginTask;
use App\Models\Bot;
use App\Models\PluginTaskRun;
use App\Models\User;
use App\Operations\Alerts;
use App\Plugins\PluginTasks;
use App\Telegram\BotRuntime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * Runs one task now, as the queue does, and returns the run it recorded.
 */
function growthRunTask(Bot $bot, string $slug, string $task): PluginTaskRun
{
    (new RunPluginTask($bot->id, $slug, $task))->handle(
        app(PluginTasks::class),
        app(BotRuntime::class),
        app(Alerts::class),
    );

    return PluginTaskRun::query()->where('bot_id', $bot->id)->where('task', $task)->latest('ran_at')->firstOrFail();
}

it('finds a task due at its time, in the bot\'s own time zone', function () {
    usePlugins(['example']);
    $bot = makeBot(['time_zone' => 'Asia/Bahrain']);
    enablePlugin($bot, 'example');
    $tasks = app(PluginTasks::class);

    expect($tasks->due($bot, CarbonImmutable::parse('2026-12-10 09:00', 'Asia/Bahrain')))
        ->toBe([['slug' => 'example', 'task' => 'daily-note']])
        ->and($tasks->due($bot, CarbonImmutable::parse('2026-12-10 10:00', 'Asia/Bahrain')))->toBe([]);
});

it('runs nothing while the bot is in maintenance', function () {
    usePlugins(['example']);
    $bot = makeBot(['in_maintenance' => true]);
    enablePlugin($bot, 'example');

    expect(app(PluginTasks::class)->due($bot, CarbonImmutable::parse('2026-12-10 09:00', 'Asia/Bahrain')))->toBe([]);
});

it('queues the due tasks when the scheduler command runs', function () {
    Queue::fake();
    usePlugins(['example']);
    $bot = makeBot(['time_zone' => 'Asia/Bahrain']);
    enablePlugin($bot, 'example');
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00', 'Asia/Bahrain'));

    expect(Artisan::call('plugins:run-tasks'))->toBe(0);

    Queue::assertPushed(RunPluginTask::class, fn (RunPluginTask $job): bool => $job->botId === $bot->id
        && $job->slug === 'example'
        && $job->task === 'daily-note');
});

it('runs a task and records it as ok', function () {
    usePlugins(['example']);
    $bot = makeBot();
    enablePlugin($bot, 'example');

    $run = growthRunTask($bot, 'example', 'daily-note');

    expect($run->status)->toBe('ok')
        ->and($run->plugin_slug)->toBe('example')
        ->and($run->error)->toBeNull();
});

it('records a failed task with its error, and never with the token', function () {
    usePlugins(['tboom']);
    $bot = makeBot();
    enablePlugin($bot, 'tboom');

    $run = growthRunTask($bot, 'tboom', 'always-fails');

    expect($run->status)->toBe('failed')
        ->and($run->error)->toBe('task boom')
        ->and($run->error)->not->toContain($bot->token);
});

it('does not start a task whose previous run is still going', function () {
    usePlugins(['example']);
    $bot = makeBot();
    enablePlugin($bot, 'example');
    $lock = Cache::lock('plugin-task:'.$bot->id.':example:daily-note', 900);
    expect($lock->get())->toBeTrue();

    (new RunPluginTask($bot->id, 'example', 'daily-note'))->handle(
        app(PluginTasks::class),
        app(BotRuntime::class),
        app(Alerts::class),
    );

    expect(PluginTaskRun::query()->where('bot_id', $bot->id)->count())->toBe(0);

    $lock->release();
});

it('runs a task now for the active bots that have the plugin, and no others', function () {
    Queue::fake();
    usePlugins(['example']);
    $active = makeBot();
    enablePlugin($active, 'example');
    $paused = makeBot(['status' => BotStatus::Paused]);
    enablePlugin($paused, 'example');

    expect(app(PluginTasks::class)->runNow('example', 'daily-note'))->toBe(1);

    Queue::assertPushed(RunPluginTask::class, 1);
});
