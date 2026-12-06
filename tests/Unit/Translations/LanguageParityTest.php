<?php

use Illuminate\Support\Arr;

/**
 * Every string in one language, as a flat map of "file.key" => text.
 *
 * @return array<string, string>
 */
function languageStrings(string $locale): array
{
    $strings = [];

    foreach (glob(dirname(__DIR__, 3).'/lang/'.$locale.'/*.php') ?: [] as $file) {
        $group = basename($file, '.php');

        foreach (Arr::dot([$group => require $file]) as $key => $text) {
            if (is_string($text)) {
                $strings[$key] = $text;
            }
        }
    }

    ksort($strings);

    return $strings;
}

/**
 * The :placeholders in a string, sorted.
 *
 * @return list<string>
 */
function placeholdersOf(string $text): array
{
    preg_match_all('/:[a-z_]+/', $text, $matches);

    $placeholders = $matches[0];
    sort($placeholders);

    return $placeholders;
}

it('has the same keys in English and Arabic', function () {
    $english = array_keys(languageStrings('en'));
    $arabic = array_keys(languageStrings('ar'));

    expect(array_values(array_diff($arabic, $english)))->toBe([])
        ->and(array_values(array_diff($english, $arabic)))->toBe([]);
});

it('keeps the same placeholders in English and Arabic', function () {
    $english = languageStrings('en');
    $arabic = languageStrings('ar');

    $mismatches = [];

    foreach ($arabic as $key => $text) {
        if (! isset($english[$key])) {
            continue;
        }

        $inArabic = placeholdersOf($text);
        $inEnglish = placeholdersOf($english[$key]);

        if ($inArabic !== $inEnglish) {
            $mismatches[$key] = ['ar' => $inArabic, 'en' => $inEnglish];
        }
    }

    expect($mismatches)->toBe([]);
});
