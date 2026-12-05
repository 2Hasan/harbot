<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Audit\AuditLogger;
use App\Enums\UserStatus;
use App\Models\BotUser;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The operator's changes to one user on one bot: the ban, and the tags (§5). Every change is audited.
 */
final class UserModeration
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function ban(BotUser $user): void
    {
        $this->changeStatus($user, UserStatus::Banned, 'user.banned');
    }

    public function unban(BotUser $user): void
    {
        if ($user->status !== UserStatus::Banned) {
            return;
        }

        $this->changeStatus($user, UserStatus::Active, 'user.unbanned');
    }

    /**
     * Replaces the user's tags on this bot. A tag of another bot is ignored.
     *
     * @param  list<int>  $tagIds
     */
    public function setTags(BotUser $user, array $tagIds): void
    {
        $kept = Tag::query()
            ->where('bot_id', $user->bot_id)
            ->whereIn('id', $tagIds)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) (is_numeric($id) ? $id : 0))
            ->values()
            ->all();

        DB::transaction(function () use ($user, $kept): void {
            DB::table('bot_user_tag')
                ->where('bot_id', $user->bot_id)
                ->where('telegram_user_id', $user->telegram_user_id)
                ->delete();

            if ($kept !== []) {
                DB::table('bot_user_tag')->insert(array_map(fn (int $tagId): array => [
                    'bot_id' => $user->bot_id,
                    'telegram_user_id' => $user->telegram_user_id,
                    'tag_id' => $tagId,
                ], $kept));
            }
        });

        $this->audit->record('user.tags_changed', $user, ['tags' => $kept]);
    }

    /**
     * The user's tags on this bot, by name.
     *
     * @return Collection<int, Tag>
     */
    public function tagsOf(BotUser $user): Collection
    {
        $tagIds = DB::table('bot_user_tag')
            ->where('bot_id', $user->bot_id)
            ->where('telegram_user_id', $user->telegram_user_id)
            ->select('tag_id');

        return Tag::query()
            ->where('bot_id', $user->bot_id)
            ->whereIn('id', $tagIds)
            ->orderBy('name')
            ->get();
    }

    private function changeStatus(BotUser $user, UserStatus $status, string $action): void
    {
        $before = $user->status;

        $user->update(['status' => $status]);

        $this->audit->record($action, $user, [
            'status_before' => $before->value,
            'status_after' => $status->value,
        ]);
    }
}
