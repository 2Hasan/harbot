<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One run of a scheduled plugin task for one bot (§9): when it ran, how long it took, and how it ended.
 *
 * @property int $id
 * @property int $bot_id
 * @property string $plugin_slug
 * @property string $task
 * @property string $status
 * @property int $duration_ms
 * @property string|null $error
 * @property Carbon $ran_at
 */
class PluginTaskRun extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'plugin_slug',
        'task',
        'status',
        'duration_ms',
        'error',
        'ran_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_id' => 'integer',
            'duration_ms' => 'integer',
            'ran_at' => 'datetime',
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
     * Runs older than 30 days are pruned daily with the other logs.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('ran_at', '<', now()->subDays(30));
    }
}
