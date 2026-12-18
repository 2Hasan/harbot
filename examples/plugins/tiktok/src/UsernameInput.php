<?php

namespace Plugins\Tiktok;

/**
 * Finds a TikTok username in what the user sent: "@name", "name", or a profile or video link.
 */
final class UsernameInput
{
    /** TikTok usernames: letters, digits, underscores, and dots, 2 to 24 characters. */
    private const USERNAME = '[A-Za-z0-9_.]{2,24}';

    public static function extract(string $input): ?string
    {
        $input = trim($input);

        if ($input === '') {
            return null;
        }

        // A profile link, or a video link, which carries the author's username too.
        if (preg_match('~^(?:https?://)?(?:www\.|m\.)?tiktok\.com/@('.self::USERNAME.')(?=[/?#]|$)~i', $input, $match) === 1) {
            return self::clean($match[1]);
        }

        if (preg_match('~^@?('.self::USERNAME.')$~', $input, $match) === 1) {
            return self::clean($match[1]);
        }

        return null;
    }

    /**
     * True for a short share link (vm.tiktok.com, vt.tiktok.com, tiktok.com/t/), which hides the username.
     */
    public static function isShortLink(string $input): bool
    {
        return preg_match('~^(?:https?://)?(?:(?:vm|vt)\.tiktok\.com/|(?:www\.)?tiktok\.com/t/)~i', trim($input)) === 1;
    }

    private static function clean(string $username): ?string
    {
        // A name made only of dots, or one that ends with a dot, is not a valid TikTok username.
        if (trim($username, '.') === '' || str_ends_with($username, '.')) {
            return null;
        }

        return strtolower($username);
    }
}
