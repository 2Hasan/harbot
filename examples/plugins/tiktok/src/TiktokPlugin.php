<?php

namespace Plugins\Tiktok;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasFreeText;
use App\Plugins\PluginContext;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use SergiX44\Nutgram\Telegram\Types\Message\LinkPreviewOptions;

/**
 * TikTok account information: /tiktok with a username or a link, or the username or link alone as free text.
 * See README.md.
 */
final class TiktokPlugin implements BotPlugin, HasFreeText
{
    /** A profile is kept this long, so repeated lookups do not go back to TikTok. */
    private const CACHE_SECONDS = 3600;

    /** A missing account is remembered this long. */
    private const MISSING_SECONDS = 300;

    /** The refresh button fetches again only when the kept copy is older than this. */
    private const REFRESH_AFTER_SECONDS = 60;

    private const HTML = 'HTML';

    public function commands(): array
    {
        return [
            'tiktok' => 'معلومات حساب تيك توك: أرسل اليوزر أو الرابط بعد الأمر',
        ];
    }

    public function register(Nutgram $bot, PluginContext $context): void
    {
        $bot->onCommand('tiktok', function (Nutgram $bot, PluginContext $context): void {
            $input = trim((string) preg_replace('/^\/tiktok(@\S+)?/i', '', (string) $bot->message()?->text));

            if ($input === '') {
                $bot->sendMessage("أرسل يوزر الحساب أو رابطه بعد الأمر، مثل:\n/tiktok khaby.lame");

                return;
            }

            $this->lookupInput($input, $bot, $context);
        });

        // tiktok:{action}:{username}. The actions are the buttons under the card.
        $bot->onCallbackQueryData('tiktok:{data}', function (Nutgram $bot, PluginContext $context): void {
            $this->button($bot, $context);
        });
    }

    public function onFreeText(string $text, Nutgram $bot, PluginContext $context): bool
    {
        if (UsernameInput::extract($text) === null && ! UsernameInput::isShortLink($text)) {
            return false;
        }

        $this->lookupInput($text, $bot, $context);

        return true;
    }

    private function lookupInput(string $input, Nutgram $bot, PluginContext $context): void
    {
        if (UsernameInput::isShortLink($input)) {
            $bot->sendMessage('الروابط المختصرة ما تبيّن اليوزر. افتح الرابط وانسخ رابط الحساب، أو أرسل اليوزر مباشرة.');

            return;
        }

        $username = UsernameInput::extract($input);

        if ($username === null) {
            $bot->sendMessage('هذا مو يوزر تيك توك صحيح. اليوزر فيه حروف إنجليزية وأرقام و _ و . بس.');

            return;
        }

        $profile = $this->profile($username, $bot, $context, fresh: false);

        if ($profile !== null) {
            $this->sendCard($profile, $bot, $context);
        }
    }

    private function button(Nutgram $bot, PluginContext $context): void
    {
        $parts = explode(':', (string) $bot->callbackQuery()?->data, 3);
        $action = $parts[1] ?? '';
        $username = UsernameInput::extract($parts[2] ?? '');

        if ($username === null) {
            $bot->answerCallbackQuery();

            return;
        }

        if ($action === 'refresh') {
            $bot->answerCallbackQuery(text: 'جاري التحديث…');
            $profile = $this->profile($username, $bot, $context, fresh: true);

            if ($profile !== null) {
                $this->sendCard($profile, $bot, $context);
            }

            return;
        }

        $profile = $this->profile($username, $bot, $context, fresh: false);

        if ($profile === null) {
            $bot->answerCallbackQuery();

            return;
        }

        $card = $this->card($context);

        match ($action) {
            'stats' => $this->answerWith($bot, $card->analysis($profile)),
            'privacy' => $this->answerWith($bot, $card->privacy($profile)),
            'photo' => $this->sendLargePicture($profile, $bot, $context),
            default => $bot->answerCallbackQuery(),
        };
    }

    private function answerWith(Nutgram $bot, string $text): void
    {
        $bot->answerCallbackQuery();
        $bot->sendMessage($text, parse_mode: self::HTML, link_preview_options: new LinkPreviewOptions(is_disabled: true));
    }

    /**
     * The profile from the cache, or from TikTok. On failure the user is told why, and null comes back.
     */
    private function profile(string $username, Nutgram $bot, PluginContext $context, bool $fresh): ?Profile
    {
        if ($context->isSimulation()) {
            return Profile::sample($username);
        }

        $cached = $context->get('profile:'.$username);

        if (is_array($cached)) {
            $profile = Profile::fromArray($cached);

            if (! $fresh || time() - $profile->fetchedAt < self::REFRESH_AFTER_SECONDS) {
                return $profile;
            }
        }

        if (! $fresh && $context->get('missing:'.$username) === true) {
            $bot->sendMessage(LookupFailed::notFound()->userMessage());

            return null;
        }

        $bot->sendChatAction('typing');

        try {
            $profile = (new ProfileFetcher)->fetch($username);
        } catch (LookupFailed $e) {
            // A warning, not $context->log(), which writes at info level: production logs usually start at warning.
            Log::warning('TikTok lookup failed', [
                'bot_id' => $context->bot()->id,
                'plugin' => $context->plugin(),
                'username' => $username,
                'reason' => $e->reason,
                'detail' => $e->getMessage(),
            ]);

            if ($e->reason === LookupFailed::NOT_FOUND) {
                $context->put('missing:'.$username, true, self::MISSING_SECONDS);
            }

            $bot->sendMessage($e->userMessage());

            return null;
        }

        $context->forget('missing:'.$username);
        $context->put('profile:'.$username, $profile->toArray(), self::CACHE_SECONDS);

        return $profile;
    }

    /**
     * The card as a photo with a caption. A card too long for a caption follows the photo as its own message.
     * Without a picture, or in the simulator, the card is a text message.
     */
    private function sendCard(Profile $profile, Nutgram $bot, PluginContext $context): void
    {
        $text = $this->card($context)->main($profile);
        $keyboard = $this->keyboard($profile);
        $picture = $context->isSimulation() ? null : (new ProfileFetcher)->picture($profile->avatarUrl);

        if ($picture === null) {
            $bot->sendMessage($text, parse_mode: self::HTML, reply_markup: $keyboard, link_preview_options: new LinkPreviewOptions(is_disabled: true));

            return;
        }

        $photo = InputFile::makeFromString($picture, $profile->username.'.jpg');

        if (ProfileCard::visibleLength($text) <= ProfileCard::CAPTION_LIMIT) {
            $bot->sendPhoto($photo, caption: $text, parse_mode: self::HTML, reply_markup: $keyboard);

            return;
        }

        $bot->sendPhoto($photo);
        $bot->sendMessage($text, parse_mode: self::HTML, reply_markup: $keyboard, link_preview_options: new LinkPreviewOptions(is_disabled: true));
    }

    private function sendLargePicture(Profile $profile, Nutgram $bot, PluginContext $context): void
    {
        if ($context->isSimulation()) {
            $bot->answerCallbackQuery(text: 'الصورة ما تنرسل في المحاكي.');

            return;
        }

        $picture = (new ProfileFetcher)->picture($profile->avatarLargeUrl);

        if ($picture === null) {
            $bot->answerCallbackQuery(text: 'ما قدرت أحمّل الصورة. جرّب زر التحديث.', show_alert: true);

            return;
        }

        $bot->answerCallbackQuery();
        $bot->sendDocument(InputFile::makeFromString($picture, 'tiktok-'.$profile->username.'.jpg'), caption: '@'.$profile->username);
    }

    private function keyboard(Profile $profile): InlineKeyboardMarkup
    {
        $data = static fn (string $action): string => 'tiktok:'.$action.':'.$profile->username;

        return (new InlineKeyboardMarkup)
            ->addRow(
                new InlineKeyboardButton(text: '📈 التحليل', callback_data: $data('stats')),
                new InlineKeyboardButton(text: '🔐 الخصوصية', callback_data: $data('privacy')),
            )
            ->addRow(
                new InlineKeyboardButton(text: '🖼️ الصورة بدقة عالية', callback_data: $data('photo')),
                new InlineKeyboardButton(text: '🔄 تحديث', callback_data: $data('refresh')),
            )
            ->addRow(new InlineKeyboardButton(text: 'فتح الحساب في تيك توك', url: $profile->url()));
    }

    private function card(PluginContext $context): ProfileCard
    {
        return new ProfileCard($context->bot()->time_zone ?: 'UTC');
    }
}
