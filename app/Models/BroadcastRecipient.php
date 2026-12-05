<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RecipientStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One user a broadcast is sent to, with what happened to that message (§7).
 *
 * @property int $id
 * @property int $broadcast_id
 * @property int $telegram_user_id
 * @property RecipientStatus $status
 * @property string|null $error
 * @property Carbon|null $sent_at
 */
class BroadcastRecipient extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'broadcast_id',
        'telegram_user_id',
        'status',
        'error',
        'sent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'broadcast_id' => 'integer',
            'telegram_user_id' => 'integer',
            'status' => RecipientStatus::class,
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Broadcast, $this>
     */
    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }

    /**
     * @return BelongsTo<TelegramUser, $this>
     */
    public function telegramUser(): BelongsTo
    {
        return $this->belongsTo(TelegramUser::class);
    }
}
