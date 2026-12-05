<?php

namespace Plugins\Example;

use App\Plugins\Contracts\BotPlugin;
use App\Plugins\Contracts\HasFreeText;
use App\Plugins\Contracts\HasScheduledTasks;
use App\Plugins\Contracts\HasStartPayload;
use App\Plugins\PluginContext;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

/**
 * The example plugin: one command of each kind, a button, a conversation, free text, and a /start payload.
 * See README.md.
 */
final class ExamplePlugin implements BotPlugin, HasFreeText, HasScheduledTasks, HasStartPayload
{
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
        $bot->onCommand('ping', function (Nutgram $bot): void {
            $bot->sendMessage('pong');
        });

        $bot->onCommand('echo', function (Nutgram $bot): void {
            $text = trim((string) preg_replace('/^\/echo(@\S+)?/', '', (string) $bot->message()?->text));

            $bot->sendMessage($text === '' ? 'اكتب نصًا بعد الأمر.' : $text);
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
