<?php

declare(strict_types=1);

namespace App\Models;

use App\Design\BotMark;
use App\Enums\BotStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * One Telegram bot. The token and the webhook secret are encrypted at rest (§3, §11).
 *
 * @property int $id
 * @property string $uuid
 * @property int $telegram_id
 * @property string|null $username
 * @property string $name
 * @property string $token
 * @property string $webhook_secret
 * @property string|null $photo_path
 * @property BotStatus $status
 * @property string $time_zone
 */
class Bot extends Model
{
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'uuid',
        'telegram_id',
        'username',
        'name',
        'token',
        'webhook_secret',
        'photo_path',
        'status',
        'time_zone',
        'webhook_pending_updates',
        'webhook_last_error',
        'webhook_last_error_at',
        'webhook_checked_at',
        'flood_limit',
        'flood_cooldown',
        'in_maintenance',
        'maintenance_message',
    ];

    /** @var list<string> */
    protected $hidden = [
        'token',
        'webhook_secret',
    ];

    protected static function booted(): void
    {
        static::creating(function (Bot $bot): void {
            $bot->uuid ??= (string) Str::uuid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'status' => BotStatus::class,
            'telegram_id' => 'integer',
            'webhook_pending_updates' => 'integer',
            'webhook_last_error_at' => 'datetime',
            'webhook_checked_at' => 'datetime',
            'flood_limit' => 'integer',
            'flood_cooldown' => 'integer',
            'in_maintenance' => 'boolean',
        ];
    }

    /**
     * Every installed plugin with its assignment for this bot (§4, per-bot assignment).
     *
     * @return BelongsToMany<Plugin, $this>
     */
    public function plugins(): BelongsToMany
    {
        return $this->belongsToMany(Plugin::class, 'bot_plugin', 'bot_id', 'plugin_id')
            ->withPivot(['enabled', 'free_text', 'free_text_priority'])
            ->withTimestamps();
    }

    /**
     * The users this bot has seen, with their status on this bot (§5).
     *
     * @return HasMany<BotUser, $this>
     */
    public function botUsers(): HasMany
    {
        return $this->hasMany(BotUser::class);
    }

    /**
     * The tracking links of this bot (§9).
     *
     * @return HasMany<StartLink, $this>
     */
    public function startLinks(): HasMany
    {
        return $this->hasMany(StartLink::class);
    }

    /**
     * @return HasMany<Tag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    /**
     * A bot receives updates only when it is active and not deleted.
     */
    public function isActive(): bool
    {
        return $this->status === BotStatus::Active && ! $this->trashed();
    }

    /**
     * The token as shown in the panel: the bot id and the last four characters (§3).
     */
    public function maskedToken(): string
    {
        return Str::before($this->token, ':').':••••••'.Str::substr($this->token, -4);
    }

    /**
     * The profile photo when the bot has one, otherwise its generated mark (§3, §12).
     */
    /**
     * Whether Telegram reported a problem with this bot in the last day: a webhook error, or a token it no longer
     * accepts (§6). The health page and the navigation both show it.
     */
    public function hasRecentError(): bool
    {
        return $this->webhook_last_error_at !== null
            && CarbonImmutable::parse((string) $this->webhook_last_error_at)->isAfter(now()->subDay());
    }

    public function photoUrl(): string
    {
        return $this->photo_path !== null
            ? Storage::disk('public')->url($this->photo_path)
            : BotMark::dataUri($this->telegram_id);
    }

    /**
     * The public webhook address for this bot (§3). Telegram requires HTTPS here.
     */
    public function webhookUrl(): string
    {
        return route('telegram.webhook', ['uuid' => $this->uuid]);
    }
}
