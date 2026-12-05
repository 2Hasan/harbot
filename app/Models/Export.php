<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One data export (§9): users or conversations, in CSV or Excel. It becomes ready when its file is written, and the file is deleted
 * 24 hours later.
 *
 * @property int $id
 * @property int|null $bot_id
 * @property string $kind
 * @property string $format
 * @property array<string, mixed> $filters
 * @property string $status
 * @property string|null $file_path
 * @property string|null $error
 * @property Carbon|null $expires_at
 */
class Export extends Model
{
    public const QUEUED = 'queued';

    public const READY = 'ready';

    public const FAILED = 'failed';

    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'kind',
        'format',
        'filters',
        'status',
        'file_path',
        'error',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_id' => 'integer',
            'filters' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Bot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class)->withTrashed();
    }

    public function isReady(): bool
    {
        return $this->status === self::READY
            && $this->file_path !== null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
