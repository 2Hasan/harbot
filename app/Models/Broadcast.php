<?php

declare(strict_types=1);

namespace App\Models;

use App\Broadcasts\AudienceFilters;
use App\Broadcasts\BroadcastContent;
use App\Enums\BroadcastStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One message sent to a bot's audience (§7). Its recipients are copied when sending starts.
 *
 * @property int $id
 * @property int $bot_id
 * @property array<string, mixed> $content
 * @property array<string, mixed> $filters
 * @property BroadcastStatus $status
 * @property Carbon|null $scheduled_at
 * @property int $total
 * @property int $sent
 * @property int $failed
 * @property int $blocked
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class Broadcast extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'content',
        'filters',
        'status',
        'scheduled_at',
        'total',
        'sent',
        'failed',
        'blocked',
        'started_at',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_id' => 'integer',
            'content' => 'array',
            'filters' => 'array',
            'status' => BroadcastStatus::class,
            'scheduled_at' => 'datetime',
            'total' => 'integer',
            'sent' => 'integer',
            'failed' => 'integer',
            'blocked' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * The bot stays reachable for a broadcast even after it is deleted, so the broadcast can still be settled.
     *
     * @return BelongsTo<Bot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class)->withTrashed();
    }

    /**
     * The bot that sends this broadcast. A broadcast is removed with its bot, so the bot is always there.
     */
    public function sendingBot(): Bot
    {
        return $this->bot ?? throw new \LogicException('A broadcast always has its bot.');
    }

    /**
     * @return HasMany<BroadcastRecipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(BroadcastRecipient::class);
    }

    public function contentValue(): BroadcastContent
    {
        return BroadcastContent::fromArray($this->content);
    }

    public function audienceFilters(): AudienceFilters
    {
        return AudienceFilters::fromArray($this->filters);
    }
}
