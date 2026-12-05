<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A label a bot's operator puts on users, for filtering in the panel (§5, §10).
 *
 * @property int $id
 * @property int $bot_id
 * @property string $name
 * @property string $color
 */
class Tag extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'bot_id',
        'name',
        'color',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bot_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Bot, $this>
     */
    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }
}
