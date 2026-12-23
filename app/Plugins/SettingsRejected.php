<?php

declare(strict_types=1);

namespace App\Plugins;

/**
 * The plugin did not accept the settings, so nothing was saved (§4). Each reason starts with the field's label.
 */
final class SettingsRejected extends PackageException
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(public readonly array $reasons)
    {
        $title = __('plugins.errors.settings_rejected');

        parent::__construct('settings_rejected', trim((is_string($title) ? $title : '').' '.implode(' ', $reasons)));
    }
}
