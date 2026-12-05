<?php

declare(strict_types=1);

namespace App\Exports;

use App\Audit\AuditLogger;
use App\Jobs\GenerateExport;
use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Export;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Data exports (§9): the users of a bot, or its conversations, between two dates, as CSV or Excel. Each export is recorded and audited,
 * and its file is written on the "exports" queue. A file is kept for 24 hours.
 */
final class Exporter
{
    public const DISK = 'local';

    public const FOLDER = 'exports';

    public const KIND_USERS = 'users';

    public const KIND_CONVERSATIONS = 'conversations';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Records an export and queues its file. Nothing is written until the job runs.
     *
     * @param  array<string, mixed>  $filters  The dates ("from" and "until", in the bot's time zone) and, for conversations, a Telegram user id.
     */
    public function request(string $kind, string $format, Bot $bot, array $filters): Export
    {
        $export = Export::query()->create([
            'bot_id' => $bot->id,
            'kind' => $kind,
            'format' => $format,
            'filters' => $filters,
            'status' => Export::QUEUED,
        ]);

        $this->audit->record('export.created', $export, ['kind' => $kind, 'format' => $format]);

        GenerateExport::dispatch($export->id)->afterCommit();

        return $export;
    }

    /**
     * Writes the file and marks the export ready. A file that cannot be finished is removed, so no partial file is kept.
     */
    public function build(Export $export): void
    {
        $bot = $export->bot;

        if ($bot === null) {
            throw new RuntimeException('The bot of this export no longer exists.');
        }

        Storage::disk(self::DISK)->makeDirectory(self::FOLDER);

        $path = self::FOLDER.'/'.Str::uuid()->toString().'.'.$export->format;
        $full = Storage::disk(self::DISK)->path($path);
        $writer = new ExportWriter($full, $export->format);

        try {
            $writer->open();

            foreach ($this->rows($export, $bot) as $row) {
                $writer->write($row);
            }
        } catch (Throwable $e) {
            $writer->close();

            if (is_file($full)) {
                unlink($full);
            }

            throw $e;
        }

        $writer->close();

        $export->update([
            'status' => Export::READY,
            'file_path' => $path,
            'expires_at' => now()->addDay(),
            'error' => null,
        ]);
    }

    /**
     * @return Generator<int, list<mixed>>
     */
    private function rows(Export $export, Bot $bot): Generator
    {
        return $export->kind === self::KIND_CONVERSATIONS
            ? $this->conversationRows($export, $bot)
            : $this->userRows($export, $bot);
    }

    /**
     * @return Generator<int, list<mixed>>
     */
    private function userRows(Export $export, Bot $bot): Generator
    {
        yield ['telegram_id', 'first_name', 'last_name', 'username', 'language', 'status', 'tags', 'source', 'first_seen', 'last_seen', 'messages'];

        [$from, $until] = $this->period($export->filters, $bot);

        $users = BotUser::query()
            ->with(['telegramUser', 'sourceLink'])
            ->where('bot_id', $bot->id)
            ->when($from !== null, fn (Builder $query): Builder => $query->where('last_seen_at', '>=', $from))
            ->when($until !== null, fn (Builder $query): Builder => $query->where('last_seen_at', '<', $until));

        foreach ($users->lazyById(200) as $botUser) {
            $person = $botUser->telegramUser;

            yield [
                $person?->telegram_id,
                $person?->first_name,
                $person?->last_name,
                $person?->username,
                $person?->language_code,
                $botUser->status->value,
                $this->tagsOf($bot, $botUser->telegram_user_id),
                $botUser->sourceLink?->name,
                $this->stamp($botUser->first_seen_at, $bot),
                $this->stamp($botUser->last_seen_at, $bot),
                $botUser->message_count,
            ];
        }
    }

    /**
     * @return Generator<int, list<mixed>>
     */
    private function conversationRows(Export $export, Bot $bot): Generator
    {
        yield ['sent_at', 'direction', 'user_id', 'chat_id', 'type', 'text', 'source'];

        [$from, $until] = $this->period($export->filters, $bot);
        $telegramId = is_numeric($export->filters['telegram_id'] ?? null) ? (int) $export->filters['telegram_id'] : null;

        $messages = DB::table('messages')
            ->leftJoin('telegram_users', 'telegram_users.id', '=', 'messages.telegram_user_id')
            ->leftJoin('chats', 'chats.id', '=', 'messages.chat_id')
            ->where('messages.bot_id', $bot->id)
            ->when($from !== null, fn ($query) => $query->where('messages.created_at', '>=', $from))
            ->when($until !== null, fn ($query) => $query->where('messages.created_at', '<', $until))
            ->when($telegramId !== null, fn ($query) => $query->where('telegram_users.telegram_id', $telegramId))
            ->select([
                'messages.id',
                'messages.created_at',
                'messages.direction',
                'messages.type',
                'messages.text',
                'messages.source',
                'telegram_users.telegram_id as user_telegram_id',
                'chats.telegram_chat_id as chat_telegram_id',
            ]);

        foreach ($messages->lazyById(500, 'messages.id', 'id') as $message) {
            yield [
                is_string($message->created_at) ? $this->stampOf(CarbonImmutable::parse($message->created_at, 'UTC'), $bot) : '',
                $message->direction,
                $message->user_telegram_id,
                $message->chat_telegram_id,
                $message->type,
                $message->text,
                $message->source,
            ];
        }
    }

    /**
     * The start and end of the period, in UTC. The end day is included, so the end is the start of the day after it.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    private function period(array $filters, Bot $bot): array
    {
        $from = $this->startOf($filters['from'] ?? null, $bot);
        $until = $this->startOf($filters['until'] ?? null, $bot);

        return [$from, $until?->addDay()];
    }

    private function startOf(mixed $date, Bot $bot): ?CarbonImmutable
    {
        if (! is_string($date) || $date === '') {
            return null;
        }

        return CarbonImmutable::parse($date, $bot->time_zone)->startOfDay()->utc();
    }

    private function tagsOf(Bot $bot, int $telegramUserId): string
    {
        return DB::table('bot_user_tag')
            ->join('tags', 'tags.id', '=', 'bot_user_tag.tag_id')
            ->where('bot_user_tag.bot_id', $bot->id)
            ->where('bot_user_tag.telegram_user_id', $telegramUserId)
            ->orderBy('tags.name')
            ->pluck('tags.name')
            ->implode(', ');
    }

    private function stamp(?CarbonInterface $at, Bot $bot): string
    {
        return $at === null ? '' : $this->stampOf($at, $bot);
    }

    private function stampOf(CarbonInterface $at, Bot $bot): string
    {
        return $at->copy()->timezone($bot->time_zone)->format('Y-m-d H:i');
    }
}
