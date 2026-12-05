<?php

use App\Broadcasts\AudienceFilters;
use App\Broadcasts\BroadcastContent;
use App\Broadcasts\TelegramHtml;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

it('accepts the tags Telegram allows, nested and closed in order', function () {
    expect(TelegramHtml::problem('<b>مرحبا</b> <i>و<code>سطر</code></i> <a href="https://harbot.test">رابط</a>', 4096))->toBeNull()
        ->and(TelegramHtml::problem('<pre><code class="language-php">echo 1;</code></pre>', 4096))->toBeNull()
        ->and(TelegramHtml::problem('<span class="tg-spoiler">سر</span>', 4096))->toBeNull();
});

it('refuses a tag Telegram does not support', function () {
    expect(TelegramHtml::problem('<img src="x">', 4096))->toContain('img');
});

it('refuses a tag that is never closed', function () {
    expect(TelegramHtml::problem('<b>نص', 4096))->toContain('b');
});

it('refuses tags closed out of order', function () {
    expect(TelegramHtml::problem('<b><i>نص</b></i>', 4096))->not->toBeNull();
});

it('refuses a bare <, > or & in the text, and accepts the escaped forms', function () {
    expect(TelegramHtml::problem('a < b', 4096))->not->toBeNull()
        ->and(TelegramHtml::problem('a > b', 4096))->not->toBeNull()
        ->and(TelegramHtml::problem('tea & cake', 4096))->not->toBeNull()
        ->and(TelegramHtml::problem('a &lt; b &amp; c &gt; d', 4096))->toBeNull();
});

it('refuses a link that is not http, https or tg', function () {
    expect(TelegramHtml::problem('<a href="javascript:alert(1)">x</a>', 4096))->not->toBeNull();
});

it('refuses an attribute on a tag that does not take it', function () {
    expect(TelegramHtml::problem('<b class="x">نص</b>', 4096))->not->toBeNull();
});

it('counts visible characters the way Telegram does, so an emoji is two', function () {
    expect(TelegramHtml::visibleLength('<b>😀😀</b>'))->toBe(4)
        ->and(TelegramHtml::visibleLength('a &amp; b'))->toBe(5)
        ->and(TelegramHtml::problem(str_repeat('ا', 11), 10))->toContain('10');
});

it('shows a preview with only the checked markup, and escaped attribute values', function () {
    $preview = TelegramHtml::render('<b>مرحبا</b> <a href="https://harbot.test/?a=1&b=2">رابط</a>');

    expect($preview)->toContain('<b>مرحبا</b>')
        ->and($preview)->toContain('href="https://harbot.test/?a=1&amp;b=2"')
        ->and(TelegramHtml::render('<script>x</script>'))->not->toContain('<script>');
});

it('keeps the caption within 1024 characters when a photo is attached', function () {
    $long = str_repeat('ب', 1025);

    expect((new BroadcastContent($long, 'broadcasts/a.jpg', null, []))->problem())->not->toBeNull()
        ->and((new BroadcastContent($long, null, null, []))->problem())->toBeNull();
});

it('refuses more than eight buttons, and a button link that is not a web link', function () {
    $many = array_fill(0, 9, ['text' => 'زر', 'url' => 'https://harbot.test']);

    expect((new BroadcastContent('نص', null, null, $many))->problem())->not->toBeNull()
        ->and((new BroadcastContent('نص', null, null, [['text' => 'زر', 'url' => 'tg://x']]))->problem())->not->toBeNull()
        ->and((new BroadcastContent('نص', null, null, [['text' => 'زر', 'url' => 'https://harbot.test']]))->problem())->toBeNull();
});

it('builds one button per row, with its text and link', function () {
    $markup = (new BroadcastContent('نص', null, null, [
        ['text' => 'الموقع', 'url' => 'https://harbot.test'],
        ['text' => 'الدعم', 'url' => 'https://harbot.test/support'],
    ]))->markup();

    assert($markup instanceof InlineKeyboardMarkup);

    expect($markup->inline_keyboard)->toHaveCount(2)
        ->and($markup->inline_keyboard[1][0]->url)->toBe('https://harbot.test/support');
});

it('refuses filters that include and exclude the same tag, or a bad language or day count', function () {
    expect((new AudienceFilters(null, null, [1], [1]))->problem())->not->toBeNull()
        ->and((new AudienceFilters(null, 'arabic!', [], []))->problem())->not->toBeNull()
        ->and((new AudienceFilters(null, 'ar-sa', [], []))->problem())->toBeNull()
        ->and((new AudienceFilters(4000, null, [], []))->problem())->not->toBeNull();
});

it('reads filter tag ids as whole positive numbers and drops the rest', function () {
    $filters = AudienceFilters::fromArray(['include_tags' => ['3', 'x', 0, 3, 7]]);

    expect($filters->includeTags)->toBe([3, 7]);
});
