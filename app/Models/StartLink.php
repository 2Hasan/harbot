<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A tracking link for one bot (§9). A user who starts the bot through it has this link as their source, if it was their first.
 *
 * @property int $id
 * @property int $bot_id
 * @property string $name
 * @property string $payload
 */
class StartLink extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'name',
        'payload',
    ];

    /**
     * @return BelongsTo<Bot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    /**
     * The users whose first source is this link.
     *
     * @return HasMany<BotUser, $this>
     */
    public function botUsers(): HasMany
    {
        return $this->hasMany(BotUser::class, 'source_link_id');
    }

    /**
     * The address people open to start the bot through this link.
     */
    public function url(): ?string
    {
        $username = $this->bot?->username;

        return $username === null ? null : 'https://t.me/'.$username.'?start='.$this->payload;
    }
}
