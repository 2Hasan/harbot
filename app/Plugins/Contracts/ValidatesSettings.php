<?php

declare(strict_types=1);

namespace App\Plugins\Contracts;

use App\Models\Bot;

/**
 * Checks a plugin's settings before they are saved (§4), for example by calling the outside service with the API key.
 */
interface ValidatesSettings
{
    /**
     * Returns a message for each field that is wrong, keyed by the field's key. An empty array accepts the values.
     *
     * $values holds every setting as it would be after the save, with secrets decrypted. $bot is the bot whose page the
     * form is on, or null for the settings shared by every bot.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    public function validateSettings(array $values, ?Bot $bot): array;
}
