<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Models\BotUser;
use App\Models\Message;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The conversation with one user on one bot (§5, §12): every message they sent, and every message sent to them.
 *
 * Messages the user wrote in a group are included. The bot's own posts in a group are not, because they belong to no user.
 */
final class UserHistory
{
    public const PER_PAGE = 30;

    /**
     * Newest first. The page shows them oldest first at the top of the page.
     *
     * @return LengthAwarePaginator<int, Message>
     */
    public static function of(BotUser $user, string $search = ''): LengthAwarePaginator
    {
        return Message::query()
            ->with('chat')
            ->where('bot_id', $user->bot_id)
            ->where('telegram_user_id', $user->telegram_user_id)
            ->when($search !== '', fn (Builder $query): Builder => $query->matching($search))
            ->latest('created_at')
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }
}
