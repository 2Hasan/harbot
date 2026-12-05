<?php

declare(strict_types=1);

namespace App\Telegram;

use App\Models\Bot;
use App\Plugins\Contracts\HasStartPayload;
use App\Plugins\FreeTextRouter;
use App\Plugins\PluginCall;
use App\Plugins\PluginContext;
use App\Plugins\PluginNutgram;
use App\Plugins\PluginRegistry;
use App\Settings\GeneralSettings;
use App\Telegram\Updates\UpdateTrace;
use Illuminate\Support\Str;

/**
 * The system's own commands and fallbacks (§4, §3). /start and /help belong to the system. Everything else
 * is a plugin's: /ping, which was temporary, is gone since the example plugin took over in phase 3.
 */
final class BuiltInHandlers
{
    public function __construct(
        private readonly FreeTextRouter $freeText,
        private readonly PluginRegistry $registry,
    ) {}

    /**
     * The handlers take no parameters. Nutgram resolves typed parameters through its container, which does not
     * know the PluginNutgram class, so the bot is captured here instead.
     */
    public function register(PluginNutgram $nutgram, Bot $bot): void
    {
        // Nutgram matches "/start" only when nothing follows it, so the payload form is registered too.
        $nutgram->onCommand('start', function () use ($nutgram, $bot): void {
            $this->start($nutgram, $bot);
        });

        $nutgram->onCommand('start {arguments}', function () use ($nutgram, $bot): void {
            $this->start($nutgram, $bot);
        });

        $nutgram->onCommand('help', function () use ($nutgram): void {
            $nutgram->sendMessage($this->helpText($nutgram));
            app(UpdateTrace::class)->handledBy('system');
        });

        $nutgram->fallback(function () use ($nutgram, $bot): void {
            $this->fallback($nutgram, $bot);
        });
    }

    private function fallback(PluginNutgram $nutgram, Bot $bot): void
    {
        // Every callback must be answered, or the user's button keeps spinning (§3).
        if ($nutgram->callbackQuery() !== null) {
            $nutgram->answerCallbackQuery(text: __('telegram.replies.callback_unhandled'));

            return;
        }

        $text = (string) $nutgram->message()?->text;

        if ($text === '') {
            return;
        }

        // An unknown command gets a reply in private chats only. Groups stay silent (§3).
        if (str_starts_with($text, '/')) {
            if (PluginCall::isPrivateChat($nutgram)) {
                $nutgram->sendMessage(app(GeneralSettings::class)->unknownCommandReply() ?? __('telegram.replies.unknown_command'));
                app(UpdateTrace::class)->handledBy('system');
            }

            return;
        }

        $this->freeText->route($bot, $nutgram, $text);
    }

    /**
     * /start replies with the welcome, unless its payload belongs to an enabled plugin (§4).
     * A payload that starts with "src_" is start-link tracking, which arrives in phase 10. Until then it is a plain welcome.
     */
    private function start(PluginNutgram $nutgram, Bot $bot): void
    {
        $payload = $this->payloadOf((string) $nutgram->message()?->text);

        // A tracking link records its source for a new user (§9). The welcome and the plugins go on as before.
        if ($payload !== null) {
            app(StartLinks::class)->attribute($bot, $nutgram->user()?->id, $payload);
        }

        if ($payload !== null && str_contains($payload, '_')) {
            $slug = Str::before($payload, '_');
            $rest = Str::after($payload, '_');
            $manifest = collect($nutgram->registeredPlugins())->firstWhere('slug', $slug);

            if ($manifest !== null) {
                $plugin = $this->registry->instantiate($manifest);

                if ($plugin instanceof HasStartPayload) {
                    PluginCall::run(
                        $slug,
                        $bot,
                        $nutgram,
                        function (PluginContext $context) use ($plugin, $rest, $nutgram): mixed {
                            $plugin->onStart($rest, $nutgram, $context);

                            return null;
                        },
                    );

                    return;
                }
            }
        }

        $nutgram->sendMessage(__('telegram.replies.start'));
        app(UpdateTrace::class)->handledBy('system');
    }

    /**
     * The text after "/start ", or null when there is none.
     */
    private function payloadOf(string $text): ?string
    {
        $parts = explode(' ', trim($text), 2);

        return isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : null;
    }

    /**
     * /help lists the system's commands and the commands of the plugins enabled for this bot (§4).
     */
    private function helpText(PluginNutgram $nutgram): string
    {
        $lines = [
            __('telegram.replies.help_heading'),
            '/start — '.__('telegram.commands.start'),
            '/help — '.__('telegram.commands.help'),
        ];

        foreach ($nutgram->registeredPlugins() as $manifest) {
            foreach ($manifest->commands as $command => $description) {
                $lines[] = '/'.$command.' — '.$description;
            }
        }

        return implode("\n", $lines);
    }
}
