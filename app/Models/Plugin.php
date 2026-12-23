<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An installed plugin (§4). The code lives in the plugins folder; this row records that it is installed.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $version
 * @property string|null $description
 * @property string $path
 * @property string $status
 * @property array<string, mixed>|null $settings
 */
class Plugin extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'slug',
        'name',
        'version',
        'description',
        'path',
        'status',
        'broken_reason',
        'settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // The settings shared by every bot (§4). A secret inside is encrypted on its own.
            'settings' => 'array',
        ];
    }

    /**
     * The bots this plugin is assigned to, with the assignment's flags (§4, per-bot assignment).
     *
     * @return BelongsToMany<Bot, $this>
     */
    public function bots(): BelongsToMany
    {
        return $this->belongsToMany(Bot::class, 'bot_plugin', 'plugin_id', 'bot_id')
            ->withPivot(['enabled', 'free_text', 'free_text_priority'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<PluginAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(PluginAssignment::class, 'plugin_id');
    }
}
