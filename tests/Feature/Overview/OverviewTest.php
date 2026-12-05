<?php

use App\Broadcasts\AudienceFilters;
use App\Broadcasts\BroadcastContent;
use App\Enums\BroadcastStatus;
use App\Enums\UpdateResult;
use App\Filament\Pages\OverviewPage;
use App\Models\Bot;
use App\Models\Broadcast;
use App\Models\Chat;
use App\Models\Message;
use App\Models\TelegramUser;
use App\Models\UpdateLog;
use App\Models\User;
use App\Overview\AttentionItem;
use App\Overview\OverviewSummary;
use App\Stats\StatsSeries;
use Carbon\CarbonInterface;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * The attention item with the given label, or null when the overview does not show it.
 */
function overviewItem(string $label): ?AttentionItem
{
    foreach (app(OverviewSummary::class)->build()['attention'] as $item) {
        if ($item->label === $label) {
            return $item;
        }
    }

    return null;
}

/**
 * Logs one update for a bot at the given time.
 */
function overviewLog(Bot $bot, UpdateResult $result, string $command, CarbonInterface $at): void
{
    UpdateLog::query()->create([
        'bot_id' => $bot->id,
        'command' => $command,
        'result' => $result,
        'duration_ms' => 5,
        'created_at' => $at,
    ]);
}

/**
 * Records one incoming text message from a Telegram user in a private chat with the bot.
 */
function overviewIncoming(Bot $bot, int $telegramId): void
{
    $person = TelegramUser::query()->firstOrCreate(['telegram_id' => $telegramId], ['first_name' => 'Ali']);
    $chat = Chat::query()->firstOrCreate(
        ['bot_id' => $bot->id, 'telegram_chat_id' => $telegramId],
        ['type' => 'private'],
    );

    Message::query()->create([
        'bot_id' => $bot->id,
        'chat_id' => $chat->id,
        'telegram_user_id' => $person->id,
        'direction' => 'in',
        'type' => 'text',
        'text' => 'مرحبا',
        'search_text' => 'مرحبا',
    ]);
}

it('says that nothing needs attention on a quiet installation', function () {
    makeBot();

    expect(app(OverviewSummary::class)->build()['attention'])->toBe([]);

    Livewire::test(OverviewPage::class)
        ->assertSee(__('overview.attention.empty'));
});

it('counts failed updates from the last 24 hours and leaves out older ones', function () {
    $bot = makeBot();
    overviewLog($bot, UpdateResult::Failed, '/ping', now()->subHours(2));
    overviewLog($bot, UpdateResult::Failed, '/ping', now()->subDays(3));
    overviewLog($bot, UpdateResult::Handled, '/ping', now()->subHour());

    $summary = app(OverviewSummary::class)->build();

    expect(overviewItem(__('overview.attention.failed_updates'))?->count)->toBe(1)
        ->and($summary['updates'])->toBe(2)
        ->and($summary['failed'])->toBe(1);
});

it('lists bots in maintenance and broadcasts being sent, and nothing else', function () {
    $bot = makeBot(['in_maintenance' => true]);
    Broadcast::query()->create([
        'bot_id' => $bot->id,
        'content' => (new BroadcastContent('مرحبًا بكم', null, null, []))->toArray(),
        'filters' => (new AudienceFilters(null, null, [], []))->toArray(),
        'status' => BroadcastStatus::Sending,
    ]);
    Broadcast::query()->create([
        'bot_id' => $bot->id,
        'content' => (new BroadcastContent('مسودة', null, null, []))->toArray(),
        'filters' => (new AudienceFilters(null, null, [], []))->toArray(),
        'status' => BroadcastStatus::Draft,
    ]);

    expect(overviewItem(__('overview.attention.maintenance'))?->count)->toBe(1)
        ->and(overviewItem(__('overview.attention.broadcasts'))?->count)->toBe(1)
        ->and(overviewItem(__('overview.attention.failed_updates')))->toBeNull();

    Livewire::test(OverviewPage::class)
        ->assertSee(__('overview.attention.maintenance'))
        ->assertSee(__('overview.attention.broadcasts'))
        ->assertDontSee(__('overview.attention.empty'));
});

it('ranks the commands used in the last 24 hours and skips free text and buttons', function () {
    $bot = makeBot();
    overviewLog($bot, UpdateResult::Handled, '/start', now()->subHours(1));
    overviewLog($bot, UpdateResult::Handled, '/start', now()->subHours(2));
    overviewLog($bot, UpdateResult::Handled, '/help', now()->subHours(3));
    overviewLog($bot, UpdateResult::Handled, '/ping', now()->subDays(5));
    overviewLog($bot, UpdateResult::Unhandled, '(text)', now()->subHours(1));
    overviewLog($bot, UpdateResult::Handled, '(button)', now()->subHours(1));

    expect(app(OverviewSummary::class)->build()['commands'])->toBe([
        ['command' => '/start', 'executions' => 2],
        ['command' => '/help', 'executions' => 1],
    ]);
});

it('adds up the messages and active users of every bot in the chart series', function () {
    $first = makeBot();
    $second = makeBot();

    overviewIncoming($first, 901);
    overviewIncoming($first, 901);
    overviewIncoming($second, 902);

    $series = app(StatsSeries::class)->overall(7);

    expect($series['labels'])->toHaveCount(7)
        ->and(end($series['incoming']))->toBe(3)
        ->and(end($series['active_users']))->toBe(2);
});
