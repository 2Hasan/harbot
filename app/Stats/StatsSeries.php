<?php

declare(strict_types=1);

namespace App\Stats;

use App\Models\Bot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The numbers the charts show, one value per day, oldest first (§8). Completed days come from the rollups, and today
 * from the data as it is now, so a chart is never a day behind.
 */
final class StatsSeries
{
    public function __construct(private readonly StatsRollup $rollup) {}

    /**
     * The last days for one bot: messages in and out, active users, command executions and errors.
     *
     * @return array{labels: list<string>, incoming: list<int>, outgoing: list<int>, active_users: list<int>, executions: list<int>, errors: list<int>}
     */
    public function bot(Bot $bot, int $days): array
    {
        $dates = $this->dates($days);
        $today = $this->today();
        $live = $this->rollup->aggregate($today);

        $stored = DB::table('bot_stats_daily')
            ->where('bot_id', $bot->id)
            ->whereIn('date', $dates)
            ->get()
            ->keyBy('date');

        $commands = DB::table('command_stats_daily')
            ->selectRaw('date, sum(executions) as executions, sum(errors) as errors')
            ->where('bot_id', $bot->id)
            ->whereIn('date', $dates)
            ->groupBy('date')
            ->get()
            ->keyBy('date');

        $series = ['labels' => [], 'incoming' => [], 'outgoing' => [], 'active_users' => [], 'executions' => [], 'errors' => []];

        foreach ($dates as $date) {
            if ($date === $today->toDateString()) {
                $botRow = collect($live['bots'])->firstWhere('bot_id', $bot->id);
                $botRow = $botRow === null ? null : (object) $botRow;
                $liveCommands = collect($live['commands'])->where('bot_id', $bot->id);

                $executions = self::figure($liveCommands->sum('executions'));
                $errors = self::figure($liveCommands->sum('errors'));
            } else {
                $botRow = $stored->get($date);
                $commandRow = $commands->get($date);

                $executions = self::figure(self::value($commandRow, 'executions'));
                $errors = self::figure(self::value($commandRow, 'errors'));
            }

            $series['labels'][] = $this->label($date);
            $series['incoming'][] = self::figure(self::value($botRow, 'incoming'));
            $series['outgoing'][] = self::figure(self::value($botRow, 'outgoing'));
            $series['active_users'][] = self::figure(self::value($botRow, 'active_users'));
            $series['executions'][] = $executions;
            $series['errors'][] = $errors;
        }

        return $series;
    }

    /**
     * The last days for one plugin, across every bot: its executions and errors.
     *
     * @return array{labels: list<string>, executions: list<int>, errors: list<int>}
     */
    public function plugin(string $slug, int $days): array
    {
        $dates = $this->dates($days);
        $today = $this->today();
        $liveCommands = collect($this->rollup->aggregate($today)['commands'])->where('plugin_slug', $slug);

        $commands = DB::table('command_stats_daily')
            ->selectRaw('date, sum(executions) as executions, sum(errors) as errors')
            ->where('plugin_slug', $slug)
            ->whereIn('date', $dates)
            ->groupBy('date')
            ->get()
            ->keyBy('date');

        $series = ['labels' => [], 'executions' => [], 'errors' => []];

        foreach ($dates as $date) {
            if ($date === $today->toDateString()) {
                $series['executions'][] = self::figure($liveCommands->sum('executions'));
                $series['errors'][] = self::figure($liveCommands->sum('errors'));
            } else {
                $row = $commands->get($date);

                $series['executions'][] = self::figure(self::value($row, 'executions'));
                $series['errors'][] = self::figure(self::value($row, 'errors'));
            }

            $series['labels'][] = $this->label($date);
        }

        return $series;
    }

    /**
     * The last days across every bot: messages received and users active each day. A user who is active on two bots
     * counts once for each bot.
     *
     * @return array{labels: list<string>, incoming: list<int>, active_users: list<int>}
     */
    public function overall(int $days): array
    {
        $dates = $this->dates($days);
        $today = $this->today();
        $liveBots = collect($this->rollup->aggregate($today)['bots']);

        $stored = DB::table('bot_stats_daily')
            ->selectRaw('date, sum(incoming) as incoming, sum(active_users) as active_users')
            ->whereIn('date', $dates)
            ->groupBy('date')
            ->get()
            ->keyBy('date');

        $series = ['labels' => [], 'incoming' => [], 'active_users' => []];

        foreach ($dates as $date) {
            if ($date === $today->toDateString()) {
                $incoming = self::figure($liveBots->sum('incoming'));
                $activeUsers = self::figure($liveBots->sum('active_users'));
            } else {
                $row = $stored->get($date);

                $incoming = self::figure(self::value($row, 'incoming'));
                $activeUsers = self::figure(self::value($row, 'active_users'));
            }

            $series['labels'][] = $this->label($date);
            $series['incoming'][] = $incoming;
            $series['active_users'][] = $activeUsers;
        }

        return $series;
    }

    /**
     * One field of a row from the database, or null when the row is missing.
     */
    private static function value(mixed $row, string $key): mixed
    {
        if (is_array($row)) {
            return $row[$key] ?? null;
        }

        return is_object($row) ? ($row->{$key} ?? null) : null;
    }

    /**
     * A count as an integer. Anything that is not a number, such as a missing row, counts as zero.
     */
    private static function figure(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * The dates of the period, oldest first, ending today in the statistics time zone.
     *
     * @return list<string>
     */
    private function dates(int $days): array
    {
        $today = $this->today();
        $dates = [];

        for ($back = $days - 1; $back >= 0; $back--) {
            $dates[] = $today->subDays($back)->toDateString();
        }

        return $dates;
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->rollup->timeZone())->startOfDay();
    }

    /**
     * The day as a short label in the interface language, such as "5 Dec" or "5 ديسمبر".
     */
    private function label(string $date): string
    {
        $localized = CarbonImmutable::parse($date)->locale(app()->getLocale());
        assert($localized instanceof CarbonImmutable);

        return $localized->translatedFormat('j M');
    }
}
