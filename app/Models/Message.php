<?php

declare(strict_types=1);

namespace App\Models;

use App\Conversations\MessageSearch;
use App\Enums\MessageDirection;
use App\Enums\MessageSource;
use App\Enums\MessageType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One message in a bot's history: incoming, outgoing, a callback press, or an edit (§5, §10).
 *
 * @property int $id
 * @property int $bot_id
 * @property int $chat_id
 * @property int|null $telegram_user_id
 * @property MessageDirection $direction
 * @property MessageSource|null $source
 * @property int|null $telegram_message_id
 * @property MessageType $type
 * @property string|null $text
 * @property string|null $search_text
 * @property string|null $file_id
 * @property array<string, mixed>|null $payload
 * @property bool $is_edited
 * @property bool $is_rate_limited
 * @property Carbon|null $edited_at
 * @property Carbon $created_at
 */
class Message extends Model
{
    /** Messages are never updated in place by the timestamp mechanism. Edits set edited_at. */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'chat_id',
        'telegram_user_id',
        'direction',
        'source',
        'telegram_message_id',
        'type',
        'text',
        'search_text',
        'file_id',
        'payload',
        'is_edited',
        'is_rate_limited',
        'edited_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_id' => 'integer',
            'chat_id' => 'integer',
            'telegram_user_id' => 'integer',
            'direction' => MessageDirection::class,
            'source' => MessageSource::class,
            'telegram_message_id' => 'integer',
            'type' => MessageType::class,
            'payload' => 'array',
            'is_edited' => 'boolean',
            'is_rate_limited' => 'boolean',
            'edited_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Messages whose normalized text matches every word of the term, each word as a prefix.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        $tsquery = MessageSearch::tsquery($term);

        return $tsquery === null
            ? $query->whereRaw('1 = 0')
            : $query->whereRaw("to_tsvector('simple', coalesce(search_text, '')) @@ to_tsquery('simple', ?)", [$tsquery]);
    }

    /**
     * @return BelongsTo<Bot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    /**
     * @return BelongsTo<Chat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    /**
     * @return BelongsTo<TelegramUser, $this>
     */
    public function telegramUser(): BelongsTo
    {
        return $this->belongsTo(TelegramUser::class);
    }
}
