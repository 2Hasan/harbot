<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Models\Bot;
use App\Models\BotUser;
use App\Models\Tag;
use App\Models\TelegramUser;
use Illuminate\Support\Facades\DB;

/**
 * Tags on a bot's users, changed from a plugin through PluginContext (§9). A tag that does not exist yet is created with the neutral color.
 */
final class UserTags
{
    private const NAME_LIMIT = 40;

    /**
     * Puts the tag on the user. Returns false when the name is empty or the bot has never seen the user.
     */
    public function add(Bot $bot, int $telegramId, string $name): bool
    {
        $botUser = $this->botUserOf($bot, $telegramId);
        $name = $this->normalized($name);

        if ($botUser === null || $name === null) {
            return false;
        }

        $tag = Tag::query()->firstOrCreate(
            ['bot_id' => $bot->id, 'name' => $name],
            ['color' => 'gray'],
        );

        DB::table('bot_user_tag')->insertOrIgnore([
            'bot_id' => $bot->id,
            'telegram_user_id' => $botUser->telegram_user_id,
            'tag_id' => $tag->id,
        ]);

        return true;
    }

    /**
     * Takes the tag off the user. Returns false when the user does not have it.
     */
    public function remove(Bot $bot, int $telegramId, string $name): bool
    {
        $botUser = $this->botUserOf($bot, $telegramId);
        $name = $this->normalized($name);

        if ($botUser === null || $name === null) {
            return false;
        }

        $tagId = Tag::query()->where('bot_id', $bot->id)->where('name', $name)->value('id');

        if (! is_numeric($tagId)) {
            return false;
        }

        return DB::table('bot_user_tag')
            ->where('bot_id', $bot->id)
            ->where('telegram_user_id', $botUser->telegram_user_id)
            ->where('tag_id', (int) $tagId)
            ->delete() > 0;
    }

    private function botUserOf(Bot $bot, int $telegramId): ?BotUser
    {
        return BotUser::query()
            ->where('bot_id', $bot->id)
            ->whereIn('telegram_user_id', TelegramUser::query()->select('id')->where('telegram_id', $telegramId))
            ->first();
    }

    private function normalized(string $name): ?string
    {
        $name = trim($name);

        return $name === '' ? null : mb_substr($name, 0, self::NAME_LIMIT);
    }
}
