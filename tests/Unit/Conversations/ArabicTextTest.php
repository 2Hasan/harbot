<?php

use App\Conversations\ArabicText;

it('removes the marks of vowelling and the tatweel', function () {
    expect(ArabicText::normalize('أَهْلًا'))->toBe('اهلا')
        ->and(ArabicText::normalize('مـرحـبـا'))->toBe('مرحبا');
});

it('folds the forms of alef, alef maqsura, and ta marbuta into one form', function () {
    expect(ArabicText::normalize('أحمد إبراهيم آمنة ٱلله'))->toBe('احمد ابراهيم امنه الله')
        ->and(ArabicText::normalize('مستشفى'))->toBe('مستشفي')
        ->and(ArabicText::normalize('مدرسة'))->toBe('مدرسه');
});

it('maps Arabic-Indic and Persian digits to ASCII digits', function () {
    expect(ArabicText::normalize('٢٠٢٦'))->toBe('2026')
        ->and(ArabicText::normalize('۱۲۳'))->toBe('123');
});

it('lowercases Latin letters and collapses spaces', function () {
    expect(ArabicText::normalize("  Hello \t World  "))->toBe('hello world');
});

it('has nothing to search when the text is empty or only spaces', function () {
    expect(ArabicText::normalize(null))->toBeNull()
        ->and(ArabicText::normalize(''))->toBeNull()
        ->and(ArabicText::normalize('   '))->toBeNull();
});
