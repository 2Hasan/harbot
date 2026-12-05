<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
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
    ];

    /**
     * @return HasMany<PluginAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(PluginAssignment::class, 'plugin_id');
    }
}
