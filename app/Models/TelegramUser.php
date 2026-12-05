<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A Telegram user, shared by every bot that has seen them (§5, §10). Written by the update pipeline.
 *
 * @property int $id
 * @property int $telegram_id
 * @property string $first_name
 * @property string|null $last_name
 * @property string|null $username
 * @property string|null $language_code
 * @property bool $is_premium
 */
class TelegramUser extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'telegram_id',
        'first_name',
        'last_name',
        'username',
        'language_code',
        'is_premium',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'telegram_id' => 'integer',
            'is_premium' => 'boolean',
        ];
    }

    /**
     * The name as the panel shows it: first and last name, then the username, then the id.
     */
    public function displayName(): string
    {
        $name = trim($this->first_name.' '.($this->last_name ?? ''));

        if ($name !== '') {
            return $name;
        }

        return $this->username !== null ? '@'.$this->username : (string) $this->telegram_id;
    }

    /**
     * @return HasMany<BotUser, $this>
     */
    public function botUsers(): HasMany
    {
        return $this->hasMany(BotUser::class);
    }
}
