<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A Telegram user as one bot sees them: status, first and last seen, and counts (§5, §10).
 *
 * @property int $id
 * @property int $bot_id
 * @property int $telegram_user_id
 * @property UserStatus $status
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 * @property int $message_count
 * @property int $rate_limited_count
 */
class BotUser extends Model
{
    protected $table = 'bot_user';

    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'telegram_user_id',
        'source_link_id',
        'status',
        'first_seen_at',
        'last_seen_at',
        'message_count',
        'rate_limited_count',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_id' => 'integer',
            'telegram_user_id' => 'integer',
            'status' => UserStatus::class,
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'message_count' => 'integer',
            'rate_limited_count' => 'integer',
        ];
    }

    /**
     * The bot this user belongs to. A deleted bot is included, so the history keeps its name (§3).
     *
     * @return BelongsTo<Bot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class)->withTrashed();
    }

    /**
     * The tracking link this user came in through, if any (§9).
     *
     * @return BelongsTo<StartLink, $this>
     */
    public function sourceLink(): BelongsTo
    {
        return $this->belongsTo(StartLink::class, 'source_link_id');
    }

    /**
     * @return BelongsTo<TelegramUser, $this>
     */
    public function telegramUser(): BelongsTo
    {
        return $this->belongsTo(TelegramUser::class);
    }
}
