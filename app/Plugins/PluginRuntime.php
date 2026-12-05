<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Models\Bot;
use App\Models\PluginAssignment;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Works out which plugins are enabled for a bot, and registers them on the bot's instance (§4).
 */
final class PluginRuntime
{
    public function __construct(private readonly PluginRegistry $registry) {}

    /**
     * The manifests of the plugins enabled for this bot, sorted by slug.
     *
     * @return list<PluginManifest>
     */
    public function enabledFor(Bot $bot): array
    {
        $manifests = [];

        $assignments = PluginAssignment::query()
            ->where('bot_id', $bot->id)
            ->where('enabled', true)
            ->with('plugin')
            ->get();

        foreach ($assignments as $assignment) {
            $slug = $assignment->plugin?->slug;

            if (! is_string($slug)) {
                continue;
            }

            $manifest = $this->registry->manifest($slug);

            if ($manifest !== null) {
                $manifests[$slug] = $manifest;
            }
        }

        ksort($manifests);

        return array_values($manifests);
    }

    /**
     * Registers each enabled plugin on the bot. A plugin that fails is rolled back and logged; the others still register.
     */
    public function register(PluginNutgram $nutgram, Bot $bot): void
    {
        foreach ($this->enabledFor($bot) as $manifest) {
            try {
                $plugin = $this->registry->instantiate($manifest);
            } catch (Throwable $e) {
                Log::error(sprintf('Plugin %s could not be loaded: %s', $manifest->slug, $e->getMessage()), ['bot_id' => $bot->id]);

                continue;
            }

            $nutgram->beginRegistration($manifest);

            try {
                $plugin->register($nutgram, new PluginContext($bot, $manifest->slug, $nutgram));
                $nutgram->commitRegistration();
            } catch (Throwable $e) {
                $nutgram->rollbackRegistration();

                Log::error(sprintf('Plugin %s did not register: %s', $manifest->slug, $e->getMessage()), ['bot_id' => $bot->id]);
            }
        }
    }
}
