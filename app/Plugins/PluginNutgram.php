<?php

declare(strict_types=1);

namespace App\Plugins;

use App\Models\Bot;
use BackedEnum;
use Closure;
use InvalidArgumentException;
use LogicException;
use SergiX44\Nutgram\Handlers\Handler;
use SergiX44\Nutgram\Handlers\Type\InternalCommand;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Properties\MessageType;
use SergiX44\Nutgram\Telegram\Properties\UpdateType;

/**
 * The bot instance every plugin registers on (§4, D-009, D-043).
 *
 * While a plugin registers, this class accepts only what the plugin is allowed to add: commands it declares
 * in commands(), and callback data that starts with its slug. Any other listener is refused. Each plugin's
 * registrations are all-or-nothing: if register() throws, the handlers it added are removed again.
 *
 * Outside registration, the class behaves like Nutgram, so the system's own handlers are unaffected.
 */
final class PluginNutgram extends Nutgram
{
    private ?Bot $bot = null;

    /** The plugin currently registering, or null. */
    private ?PluginManifest $current = null;

    /** The slug of the plugin currently registering, or null. */
    private ?string $registering = null;

    /** @var array<string, string> Commands the plugin being registered declared (name => description). */
    private array $declared = [];

    /** @var list<string> Commands the plugin being registered has added so far. */
    private array $adding = [];

    /** @var array<string, string> Commands already owned by a registered plugin (command => slug). */
    private array $claimed = [];

    /**
     * The handler registry as it was before the current plugin started. Same type as Nutgram's own registry.
     *
     * @var array<string, callable>|array<string, array<string, callable>>
     */
    private array $snapshot = [];

    /** @var list<PluginManifest> Plugins that registered successfully on this bot. */
    private array $plugins = [];

    private bool $callbackAnswered = false;

    /** True for a turn of the bot simulator. Such a turn is never recorded (§9). */
    private bool $simulation = false;

    public function asSimulation(): void
    {
        $this->simulation = true;
    }

    public function isSimulation(): bool
    {
        return $this->simulation;
    }

    public function attachBot(Bot $bot): void
    {
        $this->bot = $bot;
    }

    public function bot(): Bot
    {
        return $this->bot ?? throw new LogicException('No bot is attached to this instance.');
    }

    /**
     * @return list<PluginManifest>
     */
    public function registeredPlugins(): array
    {
        return $this->plugins;
    }

    public function beginRegistration(PluginManifest $manifest): void
    {
        $this->current = $manifest;
        $this->registering = $manifest->slug;
        $this->declared = $manifest->commands;
        $this->adding = [];
        $this->snapshot = $this->handlers;
    }

    public function commitRegistration(): void
    {
        $current = $this->current;

        if ($current !== null) {
            foreach ($this->adding as $command) {
                $this->claimed[$command] = $current->slug;
            }

            $this->plugins[] = $current;
        }

        $this->finishRegistration();
    }

    public function rollbackRegistration(): void
    {
        $this->handlers = $this->snapshot;
        $this->finishRegistration();
    }

    public function callbackAnswered(): bool
    {
        return $this->callbackAnswered;
    }

    public function resetCallbackAnswer(): void
    {
        $this->callbackAnswered = false;
    }

    /**
     * @param  callable|class-string|array<array-key, mixed>  $callable
     */
    public function onCommand(BackedEnum|string $command, $callable, UpdateType $target = UpdateType::MESSAGE): InternalCommand
    {
        $slug = $this->registering;

        if ($slug === null) {
            return parent::onCommand($command, $callable, $target);
        }

        $name = $command instanceof BackedEnum ? (string) $command->value : $command;

        if (! array_key_exists($name, $this->declared)) {
            throw PluginException::undeclaredCommand($name, $slug);
        }

        if (isset($this->claimed[$name]) || in_array($name, $this->adding, true)) {
            throw PluginException::duplicateCommand($name);
        }

        $this->adding[] = $name;

        $handler = $this->guard($slug, $callable);

        // Nutgram matches "/echo" only when nothing follows it, so the arguments form is registered too.
        parent::onCommand($name, $handler, $target);

        return parent::onCommand($name.' {arguments}', $handler, $target);
    }

    /**
     * @param  callable|class-string|array<array-key, mixed>  $callable
     */
    public function onCallbackQueryData(BackedEnum|string $pattern, $callable): Handler
    {
        $slug = $this->registering;

        if ($slug === null) {
            return parent::onCallbackQueryData($pattern, $callable);
        }

        $text = $pattern instanceof BackedEnum ? (string) $pattern->value : $pattern;

        if (! str_starts_with($text, $slug.':')) {
            throw PluginException::callbackPrefix($text, $slug);
        }

        return parent::onCallbackQueryData($pattern, $this->guard($slug, $callable));
    }

    /**
     * @param  callable|class-string|array<array-key, mixed>  $callable
     */
    public function onCallbackQuery($callable): Handler
    {
        $this->refuse('a catch-all callback query');

        return parent::onCallbackQuery($callable);
    }

    /**
     * @param  callable|class-string|array<array-key, mixed>  $callable
     */
    public function onText(BackedEnum|string $pattern, $callable, UpdateType $target = UpdateType::MESSAGE): Handler
    {
        $this->refuse('a text listener');

        return parent::onText($pattern, $callable, $target);
    }

    /**
     * @param  callable|class-string|array<array-key, mixed>  $callable
     */
    public function onMessageType(MessageType $type, $callable): Handler
    {
        $this->refuse('a message type listener');

        return parent::onMessageType($type, $callable);
    }

    /**
     * @param  callable|class-string|array<array-key, mixed>  $callable
     */
    public function onUpdate($callable): Handler
    {
        $this->refuse('an update listener');

        return parent::onUpdate($callable);
    }

    /**
     * @param  callable|class-string|array<array-key, mixed>  $callable
     */
    public function fallback($callable): void
    {
        $this->refuse('a fallback');

        parent::fallback($callable);
    }

    /**
     * @param  callable|class-string|array<array-key, mixed>  $callable
     */
    public function fallbackOn(UpdateType $type, $callable): void
    {
        $this->refuse('a fallback');

        parent::fallbackOn($type, $callable);
    }

    /**
     * @param  callable|class-string|array<array-key, mixed>  $callable
     */
    public function middleware($callable): void
    {
        $this->refuse('middleware');

        parent::middleware($callable);
    }

    /**
     * Records that the callback was answered, so the runtime does not answer it a second time (§3).
     */
    public function answerCallbackQuery(
        ?string $callback_query_id = null,
        ?string $text = null,
        ?bool $show_alert = null,
        ?string $url = null,
        ?int $cache_time = null,
    ): ?bool {
        $this->callbackAnswered = true;

        return parent::answerCallbackQuery($callback_query_id, $text, $show_alert, $url, $cache_time);
    }

    /**
     * Wraps a plugin handler so it runs through PluginCall: it gets a fresh context, and its failures are contained.
     */
    private function guard(string $slug, mixed $handler): Closure
    {
        if (! is_callable($handler)) {
            throw new InvalidArgumentException(sprintf('Plugin %s registered a handler that cannot be called.', $slug));
        }

        return function () use ($slug, $handler): void {
            PluginCall::run($slug, $this->bot(), $this, function (PluginContext $context) use ($handler): mixed {
                $handler($this, $context);

                return null;
            });
        };
    }

    private function refuse(string $listener): void
    {
        if ($this->registering !== null) {
            throw PluginException::listenerNotAllowed($listener, $this->registering);
        }
    }

    private function finishRegistration(): void
    {
        $this->current = null;
        $this->registering = null;
        $this->declared = [];
        $this->adding = [];
        $this->snapshot = [];
    }
}
