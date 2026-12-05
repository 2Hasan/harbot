<?php

declare(strict_types=1);

namespace App\Stats;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The daily rollups of command and bot statistics (§8). A day is counted in the statistics time zone, so it starts at local midnight.
 *
 * A day is rebuilt in one transaction, so running the rollup again for the same day changes nothing. The rollups outlive the logs
 * and messages they come from, so history survives pruning.
 */
final class StatsRollup
{
    public function timeZone(): string
    {
        return config()->string('platform.stats.time_zone', 'UTC');
    }

    /**
     * Rebuilds one day's rollups from the update logs and messages that still exist.
     */
    public function store(CarbonImmutable $day): void
    {
        $rows = $this->aggregate($day);
        $date = $day->toDateString();

        DB::transaction(function () use ($date, $rows): void {
            DB::table('command_stats_daily')->where('date', $date)->delete();
            DB::table('bot_stats_daily')->where('date', $date)->delete();

            foreach (array_chunk($rows['commands'], 500) as $chunk) {
                DB::table('command_stats_daily')->insert($chunk);
            }

            foreach (array_chunk($rows['bots'], 500) as $chunk) {
                DB::table('bot_stats_daily')->insert($chunk);
            }
        });
    }

    /**
     * The figures of one day, counted from the data that exists now. The rollup stores them, and the charts use them for today.
     *
     * Commands count the updates a plugin or a built-in handler took (handled or failed). Bot figures count messages and new users.
     *
     * @return array{commands: array<int, array<string, mixed>>, bots: array<int, array<string, mixed>>}
     */
    public function aggregate(CarbonImmutable $day): array
    {
        $date = $day->toDateString();
        $start = CarbonImmutable::parse($date, $this->timeZone())->startOfDay()->utc();
        $end = $start->addDay();

        $commands = DB::table('update_logs')
            ->selectRaw(
                'bot_id, plugin_slug, command, count(*) as executions, '
                .'count(*) filter (where result = ?) as errors, '
                .'coalesce(avg(duration_ms), 0)::int as avg_ms, '
                .'coalesce((percentile_cont(0.95) within group (order by duration_ms))::int, 0) as p95_ms',
                ['failed'],
            )
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->whereIn('result', ['handled', 'failed'])
            ->whereNotNull('plugin_slug')
            ->whereNotNull('command')
            ->groupBy('bot_id', 'plugin_slug', 'command')
            ->get()
            ->map(fn (object $row): array => [
                'date' => $date,
                'bot_id' => $row->bot_id,
                'plugin_slug' => $row->plugin_slug,
                'command' => $row->command,
                'executions' => $row->executions,
                'errors' => $row->errors,
                'avg_ms' => $row->avg_ms,
                'p95_ms' => $row->p95_ms,
            ])
            ->values()
            ->all();

        $messages = DB::table('messages')
            ->selectRaw(
                "bot_id, count(*) filter (where direction = 'in') as incoming, "
                ."count(*) filter (where direction = 'out') as outgoing, "
                ."count(distinct case when direction = 'in' then telegram_user_id end) as active_users"
            )
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)
            ->groupBy('bot_id')
            ->get()
            ->keyBy('bot_id');

        $newUsers = DB::table('bot_user')
            ->selectRaw('bot_id, count(*) as new_users')
            ->where('first_seen_at', '>=', $start)
            ->where('first_seen_at', '<', $end)
            ->groupBy('bot_id')
            ->get()
            ->keyBy('bot_id');

        $bots = [];

        foreach ($messages->keys()->merge($newUsers->keys())->unique() as $botId) {
            $message = $messages->get($botId);
            $newUser = $newUsers->get($botId);

            $bots[] = [
                'date' => $date,
                'bot_id' => $botId,
                'active_users' => self::figure($message, 'active_users'),
                'new_users' => self::figure($newUser, 'new_users'),
                'incoming' => self::figure($message, 'incoming'),
                'outgoing' => self::figure($message, 'outgoing'),
            ];
        }

        return ['commands' => $commands, 'bots' => $bots];
    }

    /**
     * One count from a row of a rollup query, as an integer. A missing row counts as zero.
     */
    private static function figure(mixed $row, string $key): int
    {
        $value = is_object($row) ? ($row->{$key} ?? null) : null;

        return is_numeric($value) ? (int) $value : 0;
    }
}
