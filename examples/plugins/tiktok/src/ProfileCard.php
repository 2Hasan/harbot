<?php

namespace Plugins\Tiktok;

use DateTimeImmutable;
use DateTimeZone;
use Locale;
use Throwable;

/**
 * Builds the texts the bot sends, in Telegram HTML: the main card, the analysis, and the privacy settings.
 * A field TikTok did not send leaves its line out.
 */
final class ProfileCard
{
    /** Telegram's limit for a photo caption. A longer card goes in its own message. */
    public const CAPTION_LIMIT = 1024;

    public function __construct(
        private readonly string $timeZone = 'UTC',
        private readonly ?int $now = null,
    ) {}

    public function main(Profile $profile): string
    {
        $name = $profile->nickname !== '' ? $profile->nickname : $profile->username;
        $lines = ['👤 <b>'.$this->e($name).'</b>'.($profile->verified ? ' ✔️' : '')];
        $lines[] = '🔗 <a href="'.$this->e($profile->url()).'">@'.$this->e($profile->username).'</a>';
        $lines[] = '🆔 المعرّف: <code>'.$this->e($profile->id).'</code>';

        if ($profile->bio !== '') {
            $lines[] = '📝 '.$this->e($profile->bio);
        }

        if ($profile->bioLink !== null) {
            $lines[] = '🌍 رابط البايو: '.$this->e($profile->bioLink);
        }

        if ($profile->live) {
            $lines[] = '🔴 <b>يبث مباشر الحين</b>';
        }

        $lines[] = '🏷️ نوع الحساب: '.$this->accountType($profile);

        if ($profile->seller) {
            $lines[] = '🛍️ بائع في TikTok Shop';
        }

        if ($profile->private) {
            $lines[] = '🔒 حساب خاص';
        }

        $lines[] = '';
        $lines[] = '📊 <b>الإحصائيات</b>';
        $lines[] = $this->pair('👥 المتابعين', $profile->followers, 'يتابع', $profile->following);
        $lines[] = $this->pair('❤️ الإعجابات', $profile->likes, '🎬 الفيديوهات', $profile->videos);
        $lines[] = $this->pair('🤝 الأصدقاء', $profile->friends, '👍 أعجب بـ', $profile->liked);

        $lines[] = '';
        $lines[] = '🗓️ <b>التواريخ</b>';
        $lines[] = 'الإنشاء: '.$this->date($profile->created());
        $lines[] = 'تعديل اليوزر: '.$this->changeDate($profile->usernameChangedAt);
        $lines[] = 'تعديل الاسم: '.$this->changeDate($profile->nicknameChangedAt);

        $place = [];

        if ($profile->region !== null) {
            $place[] = '🌐 الدولة: '.$this->e($this->country($profile->region)).' '.$this->flag($profile->region);
        }

        if ($profile->language !== null) {
            $place[] = '🗣️ اللغة: '.$this->e($this->languageName($profile->language));
        }

        if ($place !== []) {
            $lines[] = '';
            array_push($lines, ...$place);
        }

        return implode("\n", array_values(array_filter($lines, static fn (?string $line): bool => $line !== null)));
    }

    public function analysis(Profile $profile): string
    {
        $lines = ['📈 <b>تحليل @'.$this->e($profile->username).'</b>', ''];

        $lines[] = '❤️ متوسط الإعجابات لكل فيديو: '.(
            $profile->likes !== null && $profile->videos !== null && $profile->videos > 0
                ? $this->number((int) round($profile->likes / $profile->videos))
                : 'غير متاح'
        );

        $lines[] = '⚖️ نسبة المتابعين للمتابَعين: '.(
            $profile->followers !== null && $profile->following !== null && $profile->following > 0
                ? $this->decimal($profile->followers / $profile->following).' : 1'
                : 'غير متاح'
        );

        $created = $profile->created();
        $lines[] = '⏳ عمر الحساب: '.($created === null ? 'غير معروف' : $this->age($created));

        $months = $created === null ? null : max(1, ($this->now() - $created) / (30.44 * 86_400));
        $lines[] = '🎬 معدل النشر: '.(
            $months !== null && $profile->videos !== null
                ? $this->decimal($profile->videos / $months).' فيديو في الشهر'
                : 'غير متاح'
        );

        $lines[] = '';
        $lines[] = '<i>الأرقام محسوبة من الفيديوهات العامة فقط.</i>';

        return implode("\n", $lines);
    }

    public function privacy(Profile $profile): string
    {
        $lines = ['🔐 <b>خصوصية @'.$this->e($profile->username).'</b>', ''];

        $lines[] = '👁️ الحساب: '.($profile->private ? 'خاص 🔒' : 'عام');
        $lines[] = '📋 قائمة المتابَعين: '.$this->visibility($profile->followingVisibility);
        $lines[] = '⭐ الفيديوهات المفضلة: '.($profile->favoritesPublic === null ? 'غير معروف' : ($profile->favoritesPublic ? 'ظاهرة' : 'مخفية'));
        $lines[] = '💬 التعليقات: '.$this->audience($profile->commentSetting);
        $lines[] = '🎭 الدويتو: '.$this->audience($profile->duetSetting);
        $lines[] = '✂️ الستيتش: '.$this->audience($profile->stitchSetting);
        $lines[] = '⬇️ تحميل الفيديوهات: '.match ($profile->downloadSetting) {
            null => 'غير معروف',
            0 => 'مسموح',
            default => 'غير مسموح',
        };

        return implode("\n", $lines);
    }

    /**
     * The length Telegram counts for a caption: the text without its HTML tags.
     */
    public static function visibleLength(string $html): int
    {
        return mb_strlen(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function accountType(Profile $profile): string
    {
        if ($profile->organization) {
            return 'منظمة';
        }

        if ($profile->business) {
            return 'تجاري'.($profile->category !== null ? ' · '.$this->e($profile->category) : '');
        }

        return 'شخصي';
    }

    private function pair(string $leftLabel, ?int $left, string $rightLabel, ?int $right): ?string
    {
        $parts = [];

        if ($left !== null) {
            $parts[] = $leftLabel.' <b>'.$this->number($left).'</b>';
        }

        if ($right !== null) {
            $parts[] = $rightLabel.' <b>'.$this->number($right).'</b>';
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    private function changeDate(?int $timestamp): string
    {
        return $timestamp === null || $timestamp <= 0 ? 'لم يُعدَّل' : $this->date($timestamp);
    }

    private function date(?int $timestamp): string
    {
        if ($timestamp === null || $timestamp <= 0) {
            return 'غير معروف';
        }

        return (new DateTimeImmutable('@'.$timestamp))->setTimezone($this->zone())->format('d-m-Y H:i:s');
    }

    private function age(int $created): string
    {
        $from = (new DateTimeImmutable('@'.$created))->setTimezone($this->zone());
        $to = (new DateTimeImmutable('@'.max($created, $this->now())))->setTimezone($this->zone());
        $diff = $from->diff($to);

        $parts = array_filter([
            $this->count($diff->y, 'سنة', 'سنتين', 'سنوات', 'سنة'),
            $this->count($diff->m, 'شهر', 'شهرين', 'شهور', 'شهر'),
        ]);

        if ($parts === []) {
            return $this->count($diff->d, 'يوم', 'يومين', 'أيام', 'يوم') ?? 'أقل من يوم';
        }

        return implode(' و', $parts);
    }

    /**
     * Arabic counting: 1 and 2 have their own words, 3 to 10 take the plural, 11 and up the singular.
     */
    private function count(int $n, string $one, string $two, string $few, string $many): ?string
    {
        return match (true) {
            $n <= 0 => null,
            $n === 1 => $one,
            $n === 2 => $two,
            $n <= 10 => $n.' '.$few,
            default => $n.' '.$many,
        };
    }

    private function visibility(?int $value): string
    {
        return match ($value) {
            null => 'غير معروف',
            1 => 'ظاهرة',
            2, 3 => 'مخفية',
            default => 'غير معروف ('.$value.')',
        };
    }

    /**
     * TikTok's audience settings: 0 everyone, 1 friends, 3 no one.
     */
    private function audience(?int $value): string
    {
        return match ($value) {
            null => 'غير معروف',
            0 => 'الجميع',
            1 => 'الأصدقاء فقط',
            2 => 'المتابعين',
            3 => 'لا أحد',
            default => 'غير معروف ('.$value.')',
        };
    }

    private function country(string $code): string
    {
        if (class_exists(Locale::class)) {
            $name = Locale::getDisplayRegion('-'.$code, 'ar');

            if (is_string($name) && $name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }

    private function languageName(string $code): string
    {
        if (class_exists(Locale::class)) {
            $name = Locale::getDisplayLanguage($code, 'ar');

            if (is_string($name) && $name !== '' && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }

    /**
     * The flag emoji of a two-letter country code, built from the regional indicator letters.
     */
    private function flag(string $code): string
    {
        $flag = '';

        foreach (str_split(strtoupper($code)) as $letter) {
            $flag .= mb_chr(0x1F1E6 + ord($letter) - ord('A'), 'UTF-8');
        }

        return $flag;
    }

    private function number(int $value): string
    {
        return number_format($value);
    }

    private function decimal(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1), '0'), '.');
    }

    private function zone(): DateTimeZone
    {
        try {
            return new DateTimeZone($this->timeZone);
        } catch (Throwable) {
            return new DateTimeZone('UTC');
        }
    }

    private function now(): int
    {
        return $this->now ?? time();
    }

    private function e(string $text): string
    {
        // Telegram's HTML knows only numeric entities and &lt; &gt; &amp; &quot;, so the quote is &#039;, not &apos;.
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8');
    }
}
