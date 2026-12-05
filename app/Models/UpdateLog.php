<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UpdateResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One processed update: which bot, which chat and user, which plugin and command handled it, how long it took, and any error (§8).
 * Kept for a limited time, then pruned by the scheduler.
 *
 * @property int $id
 * @property int $bot_id
 * @property int|null $telegram_chat_id
 * @property int|null $telegram_user_id
 * @property string|null $plugin_slug
 * @property string|null $command
 * @property UpdateResult $result
 * @property string|null $note
 * @property int $duration_ms
 * @property string|null $error_class
 * @property string|null $error_message
 * @property string|null $trace
 * @property Carbon $created_at
 */
class UpdateLog extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'telegram_chat_id',
        'telegram_user_id',
        'plugin_slug',
        'command',
        'result',
        'note',
        'duration_ms',
        'error_class',
        'error_message',
        'trace',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_id' => 'integer',
            'telegram_chat_id' => 'integer',
            'telegram_user_id' => 'integer',
            'result' => UpdateResult::class,
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Bot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class)->withTrashed();
    }

    /**
     * Logs older than the retention period are pruned daily (§8).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(config()->integer('platform.update_log.retention_days', 30)));
    }
}
