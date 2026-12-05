<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Models\Bot;
use App\Models\PluginAssignment;
use App\Plugins\Contracts\HasFreeText;

/**
 * Offers a free-text message to the plugins the owner opted in for this bot, in priority order (§4).
 * The first plugin that handles it stops the chain. Without a taker, the message is ignored.
 */
final class FreeTextRouter
{
    public function __construct(private readonly PluginRegistry $registry) {}

    /**
     * @return bool true when a plugin handled the message
     */
    public function route(Bot $bot, PluginNutgram $nutgram, string $text): bool
    {
        $registered = [];

        foreach ($nutgram->registeredPlugins() as $manifest) {
            $registered[$manifest->slug] = $manifest;
        }

        $assignments = PluginAssignment::query()
            ->where('bot_id', $bot->id)
            ->where('enabled', true)
            ->where('free_text', true)
            ->with('plugin')
            ->get()
            ->sortBy(fn (PluginAssignment $assignment): array => [
                $assignment->free_text_priority,
                (string) $assignment->plugin?->slug,
            ]);

        foreach ($assignments as $assignment) {
            $slug = $assignment->plugin?->slug;

            if (! is_string($slug) || ! isset($registered[$slug])) {
                continue;
            }

            $plugin = $this->registry->instantiate($registered[$slug]);

            if (! $plugin instanceof HasFreeText) {
                continue;
            }

            $handled = PluginCall::run(
                $slug,
                $bot,
                $nutgram,
                fn (PluginContext $context): bool => $plugin->onFreeText($text, $nutgram, $context),
            );

            if ($handled) {
                return true;
            }
        }

        return false;
    }
}
