<?php

use Plugins\Tiktok\LookupFailed;
use Plugins\Tiktok\Profile;
use Plugins\Tiktok\ProfileCard;
use Plugins\Tiktok\ProfileParser;
use Plugins\Tiktok\UsernameInput;

// The plugin's classes are loaded by the plugin registry in the app. These parts need no app, so they are loaded directly.
foreach (['LookupFailed', 'Profile', 'ProfileParser', 'ProfileCard', 'UsernameInput'] as $class) {
    require_once dirname(__DIR__, 3).'/examples/plugins/tiktok/src/'.$class.'.php';
}

function tiktokFixture(string $name): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/tiktok/'.$name.'.html');
}

function tiktokProfile(): Profile
{
    return (new ProfileParser)->parse(tiktokFixture('profile'), 'k_al.atra');
}

// 2026-12-18 12:00:00 UTC, so ages and rates do not change with the day the tests run.
const TIKTOK_NOW = 1_797_595_200;

it('finds the username in a handle, a bare name, and profile and video links', function () {
    expect(UsernameInput::extract('@k_al.atra'))->toBe('k_al.atra')
        ->and(UsernameInput::extract('  Khaby.Lame '))->toBe('khaby.lame')
        ->and(UsernameInput::extract('https://www.tiktok.com/@k_al.atra?lang=ar'))->toBe('k_al.atra')
        ->and(UsernameInput::extract('tiktok.com/@someone'))->toBe('someone')
        ->and(UsernameInput::extract('https://m.tiktok.com/@someone/video/7400000000000000000'))->toBe('someone');
});

it('refuses text that is not a username', function () {
    expect(UsernameInput::extract('مرحبا'))->toBeNull()
        ->and(UsernameInput::extract('two words'))->toBeNull()
        ->and(UsernameInput::extract('a'))->toBeNull()
        ->and(UsernameInput::extract('ends.with.dot.'))->toBeNull()
        ->and(UsernameInput::extract('https://example.com/@someone'))->toBeNull()
        ->and(UsernameInput::extract(''))->toBeNull();
});

it('tells a short share link apart, since it hides the username', function () {
    expect(UsernameInput::isShortLink('https://vm.tiktok.com/ZSabc123/'))->toBeTrue()
        ->and(UsernameInput::isShortLink('https://www.tiktok.com/t/ZTabc/'))->toBeTrue()
        ->and(UsernameInput::isShortLink('https://www.tiktok.com/@someone'))->toBeFalse();
});

it('reads a profile from the current page format', function () {
    $profile = tiktokProfile();

    expect($profile->id)->toBe('7699896861486760968')
        ->and($profile->username)->toBe('k_al.atra')
        ->and($profile->nickname)->toBe('Khadim Al-Atrah | خادم العترة')
        ->and($profile->followers)->toBe(596)
        ->and($profile->following)->toBe(0)
        ->and($profile->likes)->toBe(20800)
        ->and($profile->videos)->toBe(32)
        ->and($profile->liked)->toBe(15)
        ->and($profile->region)->toBe('BH')
        ->and($profile->language)->toBe('ar')
        ->and($profile->business)->toBeTrue()
        ->and($profile->category)->toBe('Education')
        ->and($profile->bioLink)->toBe('linktr.ee/example')
        ->and($profile->live)->toBeFalse()
        ->and($profile->usernameChangedAt)->toBe(0)
        ->and($profile->nicknameChangedAt)->toBe(1793422522)
        ->and($profile->avatarLargeUrl)->toBe('https://p16-sign.tiktokcdn.com/large.jpeg');
});

it('works out the creation time from the account id when TikTok leaves it out', function () {
    // The top 32 bits of the id are the creation time in seconds: 23 October 2026, 16:12:22 UTC.
    expect(gmdate('Y-m-d H:i:s', (int) tiktokProfile()->created()))->toBe('2026-10-23 16:12:22');
});

it('reads the older page format too', function () {
    $profile = (new ProfileParser)->parse(tiktokFixture('sigi'), 'Old.User');

    expect($profile->username)->toBe('old.user')
        ->and($profile->followers)->toBe(1500000)
        ->and($profile->private)->toBeTrue()
        ->and($profile->verified)->toBeTrue()
        ->and($profile->live)->toBeTrue();
});

it('reports a missing account and a page without data differently', function () {
    $reason = function (string $fixture): string {
        try {
            (new ProfileParser)->parse(tiktokFixture($fixture), 'nobody');
        } catch (LookupFailed $e) {
            return $e->reason;
        }

        return 'none';
    };

    expect($reason('not-found'))->toBe(LookupFailed::NOT_FOUND)
        ->and($reason('captcha'))->toBe(LookupFailed::BLOCKED);
});

it('takes a page with no user and no missing-account code for a block, not a missing account', function () {
    try {
        (new ProfileParser)->parse(tiktokFixture('empty'), 'dx10hd');
        $reason = 'none';
    } catch (LookupFailed $e) {
        $reason = $e->reason;
    }

    expect($reason)->toBe(LookupFailed::BLOCKED);
});

it('builds the main card, with the bio escaped for Telegram HTML', function () {
    $card = (new ProfileCard('Asia/Bahrain', TIKTOK_NOW))->main(tiktokProfile());

    expect($card)->toContain('<b>Khadim Al-Atrah | خادم العترة</b>')
        ->and($card)->toContain('<code>7699896861486760968</code>')
        ->and($card)->toContain('لبيك يا حسين &lt;3 &amp; &#039;more&#039;')
        ->and($card)->toContain('👥 المتابعين <b>596</b> · يتابع <b>0</b>')
        ->and($card)->toContain('❤️ الإعجابات <b>20,800</b> · 🎬 الفيديوهات <b>32</b>')
        ->and($card)->toContain('نوع الحساب: تجاري · Education')
        ->and($card)->toContain('تعديل اليوزر: لم يُعدَّل')
        ->and($card)->toContain('🇧🇭')
        ->and($card)->not->toContain('&apos;')
        ->and($card)->not->toContain('1970');
});

it('leaves out the lines TikTok sent nothing for', function () {
    $card = (new ProfileCard('UTC', TIKTOK_NOW))->main(new Profile(id: '1', username: 'bare', nickname: ''));

    expect($card)->toContain('@bare')
        ->and($card)->not->toContain('المتابعين')
        ->and($card)->not->toContain('الدولة')
        ->and($card)->not->toContain('📝');
});

it('shows times in the bot time zone', function () {
    // 1793422522 is 31 October 2026 04:55:22 UTC, which is 07:55:22 in Bahrain.
    expect((new ProfileCard('Asia/Bahrain', TIKTOK_NOW))->main(tiktokProfile()))->toContain('تعديل الاسم: 31-10-2026 07:55:22')
        ->and((new ProfileCard('UTC', TIKTOK_NOW))->main(tiktokProfile()))->toContain('تعديل الاسم: 31-10-2026 04:55:22');
});

it('works out the analysis numbers', function () {
    $analysis = (new ProfileCard('UTC', TIKTOK_NOW))->analysis(tiktokProfile());

    expect($analysis)->toContain('متوسط الإعجابات لكل فيديو: 650')
        ->and($analysis)->toContain('نسبة المتابعين للمتابَعين: غير متاح')
        ->and($analysis)->toContain('عمر الحساب: شهر')
        ->and($analysis)->toContain('معدل النشر:');
});

it('describes the privacy settings', function () {
    $privacy = (new ProfileCard)->privacy(tiktokProfile());

    expect($privacy)->toContain('الحساب: عام')
        ->and($privacy)->toContain('قائمة المتابَعين: مخفية')
        ->and($privacy)->toContain('الفيديوهات المفضلة: مخفية')
        ->and($privacy)->toContain('التعليقات: الجميع')
        ->and($privacy)->toContain('الدويتو: الأصدقاء فقط')
        ->and($privacy)->toContain('الستيتش: لا أحد')
        ->and($privacy)->toContain('تحميل الفيديوهات: غير مسموح');
});

it('keeps a profile through the cache unchanged', function () {
    $profile = tiktokProfile();

    expect(Profile::fromArray($profile->toArray()))->toEqual($profile);
});

it('counts a caption without its HTML tags', function () {
    expect(ProfileCard::visibleLength('<b>ab</b> &amp; <a href="https://x.y">c</a>'))->toBe(6);
});
