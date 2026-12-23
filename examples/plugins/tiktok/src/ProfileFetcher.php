<?php

namespace Plugins\Tiktok;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fetches a public profile page from TikTok and reads it, and downloads profile pictures.
 * Nothing here needs a TikTok account or a key.
 */
final class ProfileFetcher
{
    private const TIMEOUT = 10;

    private const RETRY_DELAY_MICROSECONDS = 1_500_000;

    /** A profile picture larger than this is not sent. Telegram's own limit for a photo is 10 MB. */
    private const MAX_PICTURE_BYTES = 5 * 1024 * 1024;

    private const HEADERS = [
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        'Accept' => '*/*',
        'Accept-Language' => 'ar,en;q=0.8',
    ];

    public function __construct(private readonly ProfileParser $parser = new ProfileParser) {}

    /**
     * @throws LookupFailed
     */
    public function fetch(string $username): Profile
    {
        try {
            return $this->fetchOnce($username);
        } catch (LookupFailed $e) {
            if ($e->reason !== LookupFailed::BLOCKED) {
                throw $e;
            }
        }

        // TikTok sometimes sends a page without the data once, and the full page on the next request.
        usleep(self::RETRY_DELAY_MICROSECONDS);

        return $this->fetchOnce($username);
    }

    /**
     * @throws LookupFailed
     */
    private function fetchOnce(string $username): Profile
    {
        try {
            $response = Http::withHeaders(self::HEADERS)
                ->timeout(self::TIMEOUT)
                ->get('https://www.tiktok.com/@'.rawurlencode($username));
        } catch (ConnectionException $e) {
            throw LookupFailed::unavailable($e->getMessage());
        }

        if ($response->status() === 404) {
            throw LookupFailed::notFound('HTTP 404');
        }

        if (in_array($response->status(), [403, 429], true)) {
            throw LookupFailed::blocked('HTTP '.$response->status());
        }

        if (! $response->successful()) {
            throw LookupFailed::unavailable('HTTP '.$response->status());
        }

        return $this->parser->parse($response->body(), $username);
    }

    /**
     * The bytes of a profile picture, or null when it cannot be downloaded.
     */
    public function picture(?string $url): ?string
    {
        if ($url === null || preg_match('~^https://~', $url) !== 1) {
            return null;
        }

        try {
            $response = Http::withHeaders(self::HEADERS)->timeout(self::TIMEOUT)->get($url);
        } catch (Throwable) {
            return null;
        }

        $body = $response->successful() ? $response->body() : '';

        return $body !== '' && strlen($body) <= self::MAX_PICTURE_BYTES ? $body : null;
    }
}
