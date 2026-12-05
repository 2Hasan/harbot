<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A chat a bot has seen: private, group, supergroup, or channel (§10).
 *
 * @property int $id
 * @property int $bot_id
 * @property int $telegram_chat_id
 * @property string $type
 * @property string|null $title
 * @property string|null $member_status
 */
class Chat extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'telegram_chat_id',
        'type',
        'title',
        'member_status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_id' => 'integer',
            'telegram_chat_id' => 'integer',
        ];
    }

    public function isPrivate(): bool
    {
        return $this->type === 'private';
    }

    /**
     * @return BelongsTo<Bot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }
}
