<?php

declare(strict_types=1);

namespace App\Filament\Search;

use App\Filament\Pages\SystemHealthPage;
use App\Filament\Resources\Bots\BotResource;
use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\Exports\ExportResource;
use App\Filament\Resources\Plugins\PluginResource;
use App\Models\BotUser;
use App\Models\Message;
use App\Models\TelegramUser;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;
use Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider;
use Illuminate\Support\Str;

/**
 * The panel's global search, opened with Ctrl+K or ⌘K (§9). Resources are searched the way Filament searches them. Users, the text
 * of messages, and quick actions are added as their own categories.
 */
final class HarbotGlobalSearchProvider implements GlobalSearchProvider
{
    private const LIMIT = 8;

    public function getResults(string $query): GlobalSearchResults
    {
        $results = (new DefaultGlobalSearchProvider)->getResults($query) ?? GlobalSearchResults::make();
        $term = trim($query);

        if ($term === '') {
            return $results;
        }

        $users = $this->users($term);

        if ($users !== []) {
            $results->category(__('search.categories.users'), $users);
        }

        $messages = $this->messages($term);

        if ($messages !== []) {
            $results->category(__('search.categories.messages'), $messages);
        }

        $actions = $this->quickActions($term);

        if ($actions !== []) {
            $results->category(__('search.categories.actions'), $actions);
        }

        return $results;
    }

    /**
     * Users by name, username, or Telegram id. A user opens their page with the bot they were seen by most recently.
     *
     * @return list<GlobalSearchResult>
     */
    private function users(string $term): array
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        $users = TelegramUser::query()
            ->where(function ($query) use ($like, $term): void {
                $query->where('first_name', 'ilike', $like)
                    ->orWhere('last_name', 'ilike', $like)
                    ->orWhere('username', 'ilike', $like);

                if (ctype_digit($term)) {
                    $query->orWhere('telegram_id', (int) $term);
                }
            })
            ->limit(self::LIMIT)
            ->get();

        $results = [];

        foreach ($users as $user) {
            $botUser = BotUser::query()
                ->where('telegram_user_id', $user->id)
                ->orderByDesc('last_seen_at')
                ->first();

            if ($botUser === null) {
                continue;
            }

            $results[] = new GlobalSearchResult(
                title: $user->displayName(),
                url: BotResource::getUrl('user', ['record' => $botUser->bot_id, 'user' => $botUser->id]),
                details: [__('search.details.telegram_id') => (string) $user->telegram_id],
            );
        }

        return $results;
    }

    /**
     * Messages by their text, with the Arabic normalization the conversation search uses. A message opens its user's page.
     *
     * @return list<GlobalSearchResult>
     */
    private function messages(string $term): array
    {
        $messages = Message::query()
            ->matching($term)
            ->latest('created_at')
            ->limit(self::LIMIT)
            ->get();

        $results = [];

        foreach ($messages as $message) {
            $botUser = BotUser::query()
                ->where('bot_id', $message->bot_id)
                ->where('telegram_user_id', $message->telegram_user_id)
                ->first();

            if ($botUser === null) {
                continue;
            }

            $results[] = new GlobalSearchResult(
                title: Str::limit((string) $message->text, 80),
                url: BotResource::getUrl('user', ['record' => $botUser->bot_id, 'user' => $botUser->id]),
                details: [__('search.details.date') => $message->created_at->format('Y-m-d H:i')],
            );
        }

        return $results;
    }

    /**
     * The quick actions whose names contain the search.
     *
     * @return list<GlobalSearchResult>
     */
    private function quickActions(string $term): array
    {
        $actions = [
            [__('search.actions.bind_bot'), BotResource::getUrl('create')],
            [__('search.actions.upload_plugin'), PluginResource::getUrl('index')],
            [__('search.actions.broadcast'), BroadcastResource::getUrl('create')],
            [__('search.actions.export'), ExportResource::getUrl('index')],
            [__('search.actions.health'), SystemHealthPage::getUrl()],
        ];

        $needle = mb_strtolower($term);
        $results = [];

        foreach ($actions as [$title, $url]) {
            if (str_contains(mb_strtolower((string) $title), $needle)) {
                $results[] = new GlobalSearchResult(title: (string) $title, url: (string) $url);
            }
        }

        return $results;
    }
}
