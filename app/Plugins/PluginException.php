<?php

declare(strict_types=1);

namespace App\Plugins;

use RuntimeException;

/**
 * A plugin broke one of the rules in §4. The messages are for the log and the developer, not for users.
 */
class PluginException extends RuntimeException
{
    public static function invalidManifest(string $directory, string $reason): self
    {
        return new self(sprintf('Plugin in %s is invalid: %s.', $directory, $reason));
    }

    public static function notAPlugin(string $class): self
    {
        return new self(sprintf('%s does not implement BotPlugin.', $class));
    }

    public static function undeclaredCommand(string $command, string $slug): self
    {
        return new self(sprintf('Plugin %s registered /%s, which it does not declare in commands().', $slug, $command));
    }

    public static function reservedCommand(string $command): self
    {
        return new self(sprintf('/%s is a system command and cannot belong to a plugin.', $command));
    }

    public static function duplicateCommand(string $command): self
    {
        return new self(sprintf('/%s is already handled by another plugin on this bot.', $command));
    }

    public static function callbackPrefix(string $pattern, string $slug): self
    {
        return new self(sprintf('Callback data "%s" must start with "%s:" for plugin %s.', $pattern, $slug, $slug));
    }

    public static function listenerNotAllowed(string $listener, string $slug): self
    {
        return new self(sprintf('Plugin %s may not register %s. Use commands, callback queries, or conversations.', $slug, $listener));
    }
}
