<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One plugin on one bot: whether it runs there, and whether it takes free text (§4).
 * The table is bot_plugin.
 *
 * @property int $id
 * @property int $bot_id
 * @property int $plugin_id
 * @property bool $enabled
 * @property bool $free_text
 * @property int $free_text_priority
 * @property array<string, mixed>|null $settings
 */
class PluginAssignment extends Model
{
    /** @var string */
    protected $table = 'bot_plugin';

    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'plugin_id',
        'enabled',
        'free_text',
        'free_text_priority',
        'settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'free_text' => 'boolean',
            'free_text_priority' => 'integer',
            'settings' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Plugin, $this>
     */
    public function plugin(): BelongsTo
    {
        return $this->belongsTo(Plugin::class, 'plugin_id');
    }

    /**
     * @return BelongsTo<Bot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class, 'bot_id');
    }
}
