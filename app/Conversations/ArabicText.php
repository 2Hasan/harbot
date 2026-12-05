<?php

declare(strict_types=1);

namespace App\Conversations;

/**
 * Normalizes Arabic text for search (§5). The same normalization runs on what is stored and on what is searched,
 * so a search for one spelling finds the other: "أهلاً" and "اهلا", "مدرسة" and "مدرسه", "٥" and "5".
 */
final class ArabicText
{
    /** Tashkeel, the tatweel, and the Quranic annotation marks. */
    private const STRIP = '/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06DC}\x{06DF}-\x{06E8}\x{06EA}-\x{06ED}\x{0640}]/u';

    /** Letter forms that are folded into one form. */
    private const FOLD = [
        'أ' => 'ا',
        'إ' => 'ا',
        'آ' => 'ا',
        'ٱ' => 'ا',
        'ى' => 'ي',
        'ة' => 'ه',
        'ؤ' => 'و',
        'ئ' => 'ي',
    ];

    /**
     * The searchable form of a text, or null when there is no text to search.
     */
    public static function normalize(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $text = preg_replace(self::STRIP, '', $text) ?? $text;
        $text = strtr($text, self::FOLD);
        $text = strtr($text, self::digits());
        $text = mb_strtolower($text);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * Arabic-Indic and Persian digits mapped to ASCII digits.
     *
     * @return array<string, string>
     */
    private static function digits(): array
    {
        $map = [];

        for ($digit = 0; $digit <= 9; $digit++) {
            $map[mb_chr(0x0660 + $digit)] = (string) $digit;
            $map[mb_chr(0x06F0 + $digit)] = (string) $digit;
        }

        return $map;
    }
}
