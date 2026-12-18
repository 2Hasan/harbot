<?php

namespace Plugins\Tiktok;

use RuntimeException;

/**
 * A lookup that ended without a profile. The reason decides the message the user sees.
 */
final class LookupFailed extends RuntimeException
{
    public const NOT_FOUND = 'not_found';

    public const BLOCKED = 'blocked';

    public const UNAVAILABLE = 'unavailable';

    private function __construct(public readonly string $reason, string $detail)
    {
        parent::__construct($detail);
    }

    public static function notFound(string $detail = 'The account does not exist.'): self
    {
        return new self(self::NOT_FOUND, $detail);
    }

    /** TikTok answered, but with a page that holds no profile data: a captcha or a block. */
    public static function blocked(string $detail = 'The page holds no profile data.'): self
    {
        return new self(self::BLOCKED, $detail);
    }

    /** TikTok could not be reached, or answered with an error. */
    public static function unavailable(string $detail = 'TikTok could not be reached.'): self
    {
        return new self(self::UNAVAILABLE, $detail);
    }

    public function userMessage(): string
    {
        return match ($this->reason) {
            self::NOT_FOUND => '❌ ما لقيت حساب بهاليوزر. تأكد من اليوزر وحاول مرة ثانية.',
            self::BLOCKED => '⏳ تيك توك ما سمح بالطلب الحين. جرّب بعد دقائق.',
            default => '⚠️ ما قدرت أوصل لتيك توك الحين. جرّب بعد شوي.',
        };
    }
}
