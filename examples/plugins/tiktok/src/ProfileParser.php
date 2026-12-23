<?php

namespace Plugins\Tiktok;

/**
 * Reads a profile from the HTML of a public TikTok profile page.
 *
 * The page carries its data as JSON in a script tag. Two shapes are known: the current one
 * (__UNIVERSAL_DATA_FOR_REHYDRATION__, under webapp.user-detail) and the older one (SIGI_STATE, under UserModule).
 * Both are read, so a change back and forth on TikTok's side does not stop the plugin.
 */
final class ProfileParser
{
    /** TikTok's statusCode values for an account that does not exist (10202) or was banned (10221). */
    private const MISSING_STATUS_CODES = [10202, 10221];

    public function parse(string $html, string $username): Profile
    {
        $universal = $this->script($html, '__UNIVERSAL_DATA_FOR_REHYDRATION__');

        if ($universal !== null) {
            return $this->fromUniversal($universal, $username);
        }

        $sigi = $this->script($html, 'SIGI_STATE');

        if ($sigi !== null) {
            return $this->fromSigi($sigi, $username);
        }

        throw LookupFailed::blocked();
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function fromUniversal(array $data, string $username): Profile
    {
        $detail = $data['__DEFAULT_SCOPE__']['webapp.user-detail'] ?? null;

        if (! is_array($detail)) {
            throw LookupFailed::blocked('The page has no user-detail section.');
        }

        $user = $detail['userInfo']['user'] ?? null;

        if (! is_array($user) || $this->text($user['id'] ?? null) === null) {
            $status = $this->number($detail['statusCode'] ?? null);

            // Only these codes say the account does not exist or was banned. TikTok also sends a page with no user and
            // another code, or none, when it holds the data back from a request: that is a block, not a missing account.
            if (in_array($status, self::MISSING_STATUS_CODES, true)) {
                throw LookupFailed::notFound('statusCode '.$status);
            }

            throw LookupFailed::blocked('No user in the page, statusCode '.var_export($status, true));
        }

        $stats = is_array($detail['userInfo']['stats'] ?? null) ? $detail['userInfo']['stats'] : [];
        $statsV2 = is_array($detail['userInfo']['statsV2'] ?? null) ? $detail['userInfo']['statsV2'] : [];

        return $this->build($user, $statsV2 + $stats, $username);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function fromSigi(array $data, string $username): Profile
    {
        $users = $data['UserModule']['users'] ?? null;

        if (! is_array($users)) {
            throw LookupFailed::blocked('The page has no UserModule section.');
        }

        $key = $this->findKey($users, $username);
        $user = $key === null ? null : $users[$key];

        if (! is_array($user) || $this->text($user['id'] ?? null) === null) {
            throw LookupFailed::notFound();
        }

        $stats = $data['UserModule']['stats'][$key] ?? [];

        return $this->build($user, is_array($stats) ? $stats : [], $username);
    }

    /**
     * @param  array<array-key, mixed>  $user
     * @param  array<array-key, mixed>  $stats
     */
    private function build(array $user, array $stats, string $username): Profile
    {
        $commerce = is_array($user['commerceUserInfo'] ?? null) ? $user['commerceUserInfo'] : [];
        $bioLink = is_array($user['bioLink'] ?? null) ? $this->text($user['bioLink']['link'] ?? null) : null;
        $region = $this->text($user['region'] ?? null);
        $roomId = $this->text($user['roomId'] ?? null);

        return new Profile(
            id: (string) $this->text($user['id']),
            username: $this->text($user['uniqueId'] ?? null) ?? $username,
            nickname: (string) ($this->text($user['nickname'] ?? null) ?? ''),
            bio: trim((string) ($this->text($user['signature'] ?? null) ?? '')),
            bioLink: $bioLink,
            verified: ($user['verified'] ?? false) === true,
            private: ($user['privateAccount'] ?? false) === true || ($user['secret'] ?? false) === true,
            avatarUrl: $this->text($user['avatarMedium'] ?? null) ?? $this->text($user['avatarThumb'] ?? null),
            avatarLargeUrl: $this->text($user['avatarLarger'] ?? null) ?? $this->text($user['avatarMedium'] ?? null),
            followers: $this->number($stats['followerCount'] ?? null),
            following: $this->number($stats['followingCount'] ?? null),
            likes: $this->number($stats['heartCount'] ?? $stats['heart'] ?? null),
            videos: $this->number($stats['videoCount'] ?? null),
            friends: $this->number($stats['friendCount'] ?? null),
            liked: $this->number($stats['diggCount'] ?? null),
            createdAt: $this->number($user['createTime'] ?? null),
            usernameChangedAt: $this->number($user['uniqueIdModifyTime'] ?? null),
            nicknameChangedAt: $this->number($user['nickNameModifyTime'] ?? null),
            region: $region !== null && preg_match('/^[A-Za-z]{2}$/', $region) === 1 ? strtoupper($region) : null,
            language: $this->text($user['language'] ?? null),
            live: $roomId !== null && $roomId !== '0',
            business: ($commerce['commerceUser'] ?? false) === true,
            category: $this->text($commerce['category'] ?? null),
            organization: ($user['isOrganization'] ?? 0) == 1,
            seller: ($user['ttSeller'] ?? false) === true,
            favoritesPublic: is_bool($user['openFavorite'] ?? null) ? $user['openFavorite'] : null,
            followingVisibility: $this->number($user['followingVisibility'] ?? null),
            commentSetting: $this->number($user['commentSetting'] ?? null),
            duetSetting: $this->number($user['duetSetting'] ?? null),
            stitchSetting: $this->number($user['stitchSetting'] ?? null),
            downloadSetting: $this->number($user['downloadSetting'] ?? null),
            fetchedAt: time(),
        );
    }

    /**
     * The JSON inside <script id="$id">, or null when the tag is missing or does not hold a JSON object.
     *
     * @return array<array-key, mixed>|null
     */
    private function script(string $html, string $id): ?array
    {
        $pattern = '/<script[^>]*\bid="'.preg_quote($id, '/').'"[^>]*>(.*?)<\/script>/s';

        if (preg_match($pattern, $html, $match) !== 1) {
            return null;
        }

        $data = json_decode($match[1], true, 512, JSON_BIGINT_AS_STRING);

        return is_array($data) ? $data : null;
    }

    /**
     * @param  array<array-key, mixed>  $users
     */
    private function findKey(array $users, string $username): ?string
    {
        foreach (array_keys($users) as $key) {
            if (strcasecmp((string) $key, $username) === 0) {
                return (string) $key;
            }
        }

        return null;
    }

    private function text(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = sprintf('%.0f', $value);
        }

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function number(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return (int) $value;
        }

        return is_string($value) && preg_match('/^\d{1,18}$/', $value) === 1 ? (int) $value : null;
    }
}
