<?php

use App\Enums\UserStatus;
use App\Filament\Search\HarbotGlobalSearchProvider;
use App\Models\BotUser;
use App\Models\Chat;
use App\Models\Message;
use App\Models\TelegramUser;
use App\Models\User;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Illuminate\Contracts\Support\Htmlable;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * The title of one search result, as text.
 */
function growthTitleOf(mixed $result): string
{
    if (! $result instanceof GlobalSearchResult) {
        return '';
    }

    return $result->title instanceof Htmlable ? $result->title->toHtml() : $result->title;
}

/**
 * The titles of the results in one category.
 *
 * @return list<string>
 */
function growthCategoryTitles(GlobalSearchResults $results, string $category): array
{
    $items = $results->getCategories()->get($category);

    if (! is_iterable($items)) {
        return [];
    }

    $titles = [];

    foreach ($items as $result) {
        $titles[] = growthTitleOf($result);
    }

    return $titles;
}

/**
 * The titles of every result, in every category.
 *
 * @return list<string>
 */
function growthAllTitles(GlobalSearchResults $results): array
{
    $titles = [];

    foreach ($results->getCategories() as $items) {
        if (! is_iterable($items)) {
            continue;
        }

        foreach ($items as $result) {
            $titles[] = growthTitleOf($result);
        }
    }

    return $titles;
}

it('finds a user by name, and by Telegram id', function () {
    $bot = makeBot();
    $person = TelegramUser::query()->create(['telegram_id' => 901, 'first_name' => 'سارة', 'last_name' => 'الحربي']);
    BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => $person->id,
        'status' => UserStatus::Active->value,
        'first_seen_at' => now(),
        'last_seen_at' => now(),
        'message_count' => 0,
        'rate_limited_count' => 0,
    ]);

    $byName = (new HarbotGlobalSearchProvider)->getResults('سارة');
    $byId = (new HarbotGlobalSearchProvider)->getResults('901');

    expect(growthCategoryTitles($byName, __('search.categories.users')))->toContain('سارة الحربي')
        ->and(growthCategoryTitles($byId, __('search.categories.users')))->toContain('سارة الحربي');
});

it('finds messages by their text, with the Arabic normalization of the conversation search', function () {
    $bot = makeBot();
    $chat = Chat::query()->create(['bot_id' => $bot->id, 'telegram_chat_id' => 902, 'type' => 'private']);
    $person = TelegramUser::query()->create(['telegram_id' => 902, 'first_name' => 'Ali']);
    BotUser::query()->create([
        'bot_id' => $bot->id,
        'telegram_user_id' => $person->id,
        'status' => UserStatus::Active->value,
        'first_seen_at' => now(),
        'last_seen_at' => now(),
        'message_count' => 1,
        'rate_limited_count' => 0,
    ]);
    Message::query()->create([
        'bot_id' => $bot->id,
        'chat_id' => $chat->id,
        'telegram_user_id' => $person->id,
        'direction' => 'in',
        'type' => 'text',
        'text' => 'أهلا بكم في المتجر',
        'search_text' => 'اهلا بكم في المتجر',
    ]);

    $results = (new HarbotGlobalSearchProvider)->getResults('أهلا');

    expect(growthCategoryTitles($results, __('search.categories.messages')))->toContain('أهلا بكم في المتجر');
});

it('offers the quick actions whose names match the search', function () {
    $results = (new HarbotGlobalSearchProvider)->getResults('ربط');

    expect(growthCategoryTitles($results, __('search.categories.actions')))->toContain('ربط بوت');
});

it('finds a bot by its name', function () {
    makeBot(['name' => 'بوت المتجر']);

    $results = (new HarbotGlobalSearchProvider)->getResults('المتجر');

    expect(implode(' ', growthAllTitles($results)))->toContain('بوت المتجر');
});

it('shows the bot mark beside a bot in the search', function () {
    makeBot(['name' => 'بوت المتجر']);

    $results = (new HarbotGlobalSearchProvider)->getResults('المتجر');

    expect(implode(' ', growthAllTitles($results)))->toContain('data:image/svg+xml;base64,');
});
