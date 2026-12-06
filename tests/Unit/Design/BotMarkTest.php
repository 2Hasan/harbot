<?php

use App\Design\BotMark;
use Tests\TestCase;

// BotMark labels its image with a translation, so these tests boot the application.
uses(TestCase::class);

it('is the same for the same telegram id', function () {
    expect(BotMark::svg(123456789))->toBe(BotMark::svg(123456789));
});

it('differs between bots', function () {
    expect(BotMark::svg(1))->not->toBe(BotMark::svg(2));
});

it('is symmetric from left to right', function () {
    preg_match_all('/<rect x="(\d)" y="(\d)"/', BotMark::svg(987654321), $matches, PREG_SET_ORDER);

    $cells = collect($matches)->map(fn (array $m) => [(int) $m[1], (int) $m[2]]);

    expect($cells)->not->toBeEmpty();

    foreach ($cells as [$x, $y]) {
        expect($cells->contains(fn (array $c) => $c[0] === 4 - $x && $c[1] === $y))->toBeTrue();
    }
});

it('uses the single accent color once', function () {
    expect(substr_count(BotMark::svg(555), '#A8761F'))->toBe(1);
});
