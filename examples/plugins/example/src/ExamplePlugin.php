<?php

namespace Plugins\Example;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasFreeText;
use App\Plugins\Contracts\HasScheduledTasks;
use App\Plugins\Contracts\HasSettings;
use App\Plugins\Contracts\HasStartPayload;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

/**
 * The example plugin: one command of each kind, a button, a conversation, free text, a /start payload, and settings.
 * See README.md.
 */
final class ExamplePlugin implements BotPlugin, HasFreeText, HasScheduledTasks, HasSettings, HasStartPayload
{
    /**
     * Two settings (§4). The reply to /ping is set on each bot's page. The longest text /echo repeats is set once, on the
     * plugin page, for every bot. A real plugin keeps an API key the same way, with 'scope' => 'plugin' and
     * 'secret' => true; see docs/plugins.md.
     */
    public function settings(): array
    {
        return [
            [
                'key' => 'ping_reply',
                'type' => 'text',
                'label' => ['en' => 'Reply to /ping', 'ar' => 'الرد على /ping'],
                'help' => ['en' => 'What this bot answers to /ping.', 'ar' => 'ما يرد به هذا البوت على /ping.'],
                'default' => 'pong',
            ],
            [
                'key' => 'echo_limit',
                'type' => 'number',
                'scope' => 'plugin',
                'label' => ['en' => 'Longest text /echo repeats', 'ar' => 'أطول نص يعيده /echo'],
                'help' => ['en' => 'In characters, for every bot.', 'ar' => 'بعدد الحروف، لكل البوتات.'],
                'default' => 200,
            ],
        ];
    }

    /**
     * One scheduled task: every day at nine in the bot's time zone, it writes a line to the log (§9).
     */
    public function tasks(): array
    {
        return [
            'daily-note' => [
                'cron' => '0 9 * * *',
                'handler' => function (PluginContext $context): void {
                    $context->log('مهمة يومية من إضافة المثال', ['bot' => $context->bot()->username]);
                },
            ],
        ];
    }

    public function commands(): array
    {
        return [
            'ping' => 'اختبار الاستجابة',
            'echo' => 'يعيد النص الذي تكتبه بعد الأمر',
            'ask' => 'يسألك عن اسمك ثم يرد عليك',
            'button' => 'يعرض زرًا تجريبيًا',
        ];
    }

    public function register(Nutgram $bot, PluginContext $context): void
    {
        $bot->onCommand('ping', function (Nutgram $bot, PluginContext $context): void {
            $reply = $context->setting('ping_reply');

            $bot->sendMessage(is_string($reply) && $reply !== '' ? $reply : 'pong');
        });

        $bot->onCommand('echo', function (Nutgram $bot, PluginContext $context): void {
            $text = trim((string) preg_replace('/^\/echo(@\S+)?/', '', (string) $bot->message()?->text));
            $limit = $context->setting('echo_limit');

            $bot->sendMessage($text === '' ? 'اكتب نصًا بعد الأمر.' : mb_substr($text, 0, is_int($limit) && $limit > 0 ? $limit : 200));
        });

        $bot->onCommand('ask', function (Nutgram $bot, PluginContext $context): void {
            $context->startConversation(static function (Nutgram $bot, PluginContext $context): void {
                $bot->sendMessage('أهلًا '.trim((string) $bot->message()?->text).'!');
                $context->endConversation();
            });

            $bot->sendMessage('ما اسمك؟');
        });

        $bot->onCommand('button', function (Nutgram $bot): void {
            $keyboard = new InlineKeyboardMarkup;
            $keyboard->addRow(new InlineKeyboardButton(text: 'اضغط هنا', callback_data: 'example:tap'));

            $bot->sendMessage('اختر:', reply_markup: $keyboard);
        });

        // Callback data must start with the slug and a colon (§4).
        $bot->onCallbackQueryData('example:tap', function (Nutgram $bot): void {
            $bot->answerCallbackQuery(text: 'تم الضغط.');
        });
    }

    public function onFreeText(string $text, Nutgram $bot, PluginContext $context): bool
    {
        $bot->sendMessage('استلمت رسالتك: '.$text);

        return true;
    }

    public function onStart(string $payload, Nutgram $bot, PluginContext $context): void
    {
        $bot->sendMessage('أهلًا بك. الرمز الذي وصل معك: '.$payload);
    }
}
