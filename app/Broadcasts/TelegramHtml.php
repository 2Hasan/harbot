<?php

declare(strict_types=1);

namespace App\Broadcasts;

/**
 * Checks and renders the HTML a broadcast is written in (§7). Telegram accepts a fixed set of tags, and every <, >, and &
 * that is not part of a tag or an entity must be escaped. A text Telegram would refuse is caught here, before any user gets it.
 */
final class TelegramHtml
{
    /** The tags Telegram accepts, and the attributes each may carry. */
    private const ALLOWED = [
        'b' => [],
        'strong' => [],
        'i' => [],
        'em' => [],
        'u' => [],
        'ins' => [],
        's' => [],
        'strike' => [],
        'del' => [],
        'tg-spoiler' => [],
        'blockquote' => [],
        'pre' => [],
        'span' => ['class'],
        'code' => ['class'],
        'a' => ['href'],
    ];

    private const TAG = '/^<(\/?)([a-zA-Z][a-zA-Z0-9-]*)((?:\s+[a-zA-Z-]+\s*=\s*"[^"<>]*")*)\s*(\/?)>$/';

    private const ATTRIBUTE = '/([a-zA-Z-]+)\s*=\s*"([^"<>]*)"/';

    private const ENTITY = '/&(?!(?:amp|lt|gt|quot|#[0-9]{1,7}|#x[0-9a-fA-F]{1,6});)/';

    /**
     * The problem with the HTML, as a message for the operator, or null when Telegram accepts it.
     * The limit counts visible characters the way Telegram does, in UTF-16 units.
     */
    public static function problem(string $html, int $limit): ?string
    {
        /** @var list<string> $stack Tags that are open, innermost last. */
        $stack = [];

        foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            if (str_starts_with($token, '<')) {
                $problem = self::tagProblem($token, $stack);

                if ($problem !== null) {
                    return $problem;
                }

                continue;
            }

            if (str_contains($token, '<')) {
                return __('broadcasts.errors.html_lt');
            }

            if (str_contains($token, '>')) {
                return __('broadcasts.errors.html_gt');
            }

            if (preg_match(self::ENTITY, $token) === 1) {
                return __('broadcasts.errors.html_amp');
            }
        }

        if ($stack !== []) {
            return __('broadcasts.errors.html_unclosed', ['tag' => $stack[array_key_last($stack)]]);
        }

        $length = self::visibleLength($html);

        if ($length > $limit) {
            return __('broadcasts.errors.too_long', ['limit' => $limit]);
        }

        return null;
    }

    /**
     * The number of visible characters, counted in UTF-16 units as Telegram counts them.
     */
    public static function visibleLength(string $html): int
    {
        $plain = html_entity_decode(preg_replace('/<[^>]*>/', '', $html) ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return intdiv(strlen(mb_convert_encoding($plain, 'UTF-16LE', 'UTF-8')), 2);
    }

    /**
     * The HTML as the preview shows it. Only markup that passes the check is rebuilt, with its attribute values escaped,
     * so nothing outside the allowed set reaches the page.
     */
    public static function render(string $html): string
    {
        if (self::problem($html, PHP_INT_MAX) !== null) {
            return nl2br(e($html));
        }

        $rendered = preg_replace_callback('/<[^>]*>/', function (array $match): string {
            if (preg_match(self::TAG, $match[0], $parts) !== 1) {
                return '';
            }

            [, $closing, $name, $attributes] = $parts;

            if ($closing === '/') {
                return '</'.strtolower($name).'>';
            }

            $rebuilt = '';

            foreach (self::attributes($attributes) as $attribute => $value) {
                $rebuilt .= ' '.$attribute.'="'.e($value).'"';
            }

            return '<'.strtolower($name).$rebuilt.'>';
        }, $html);

        return nl2br($rendered ?? '');
    }

    /**
     * @param  list<string>  $stack  Tags that are open, changed in place.
     */
    private static function tagProblem(string $token, array &$stack): ?string
    {
        if (preg_match(self::TAG, $token, $parts) !== 1) {
            return __('broadcasts.errors.html_tag');
        }

        [, $closing, $rawName, $attributes, $selfClosing] = $parts;
        $name = strtolower($rawName);

        if (! array_key_exists($name, self::ALLOWED)) {
            return __('broadcasts.errors.html_unsupported_tag', ['tag' => $name]);
        }

        if ($selfClosing !== '') {
            return __('broadcasts.errors.html_tag');
        }

        if ($closing === '/') {
            if ($attributes !== '' || $stack === [] || $stack[array_key_last($stack)] !== $name) {
                return __('broadcasts.errors.html_closing', ['tag' => $name]);
            }

            array_pop($stack);

            return null;
        }

        if (! self::attributesAllowed($name, $attributes)) {
            return __('broadcasts.errors.html_attribute', ['tag' => $name]);
        }

        $stack[] = $name;

        return null;
    }

    private static function attributesAllowed(string $name, string $attributes): bool
    {
        foreach (self::attributes($attributes) as $attribute => $value) {
            if (! in_array($attribute, self::ALLOWED[$name], true)) {
                return false;
            }

            $valid = match (true) {
                $name === 'a' && $attribute === 'href' => preg_match('#^(https?|tg)://\S+$#i', html_entity_decode($value)) === 1,
                $name === 'span' => $value === 'tg-spoiler',
                $name === 'code' => preg_match('/^language-[a-zA-Z0-9+#.-]+$/', $value) === 1,
                default => false,
            };

            if (! $valid) {
                return false;
            }
        }

        return true;
    }

    /**
     * The attributes of a tag as name => value. A repeated name keeps its last value.
     *
     * @return array<string, string>
     */
    private static function attributes(string $attributes): array
    {
        $found = [];

        preg_match_all(self::ATTRIBUTE, $attributes, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $found[$match[1]] = $match[2];
        }

        return $found;
    }
}
