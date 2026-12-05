<?php

declare(strict_types=1);

namespace App\Conversations;

/**
 * Turns a search term into a full-text query (§5). Every word must match, and each word matches as a prefix,
 * so a half-typed word still finds its message.
 */
final class MessageSearch
{
    private const MAX_WORDS = 8;

    /**
     * The to_tsquery expression for a term, or null when the term has no word in it.
     */
    public static function tsquery(string $term): ?string
    {
        $normalized = ArabicText::normalize($term) ?? '';

        $words = preg_split('/[^\p{L}\p{N}]+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_slice($words, 0, self::MAX_WORDS);

        if ($words === []) {
            return null;
        }

        return implode(' & ', array_map(fn (string $word): string => $word.':*', $words));
    }
}
