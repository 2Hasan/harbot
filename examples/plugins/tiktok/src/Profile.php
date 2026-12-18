<?php

namespace Plugins\Tiktok;

/**
 * One TikTok account, as its public profile page describes it. A field TikTok did not send is null,
 * so the card can leave its line out instead of showing a wrong value.
 */
final readonly class Profile
{
    public function __construct(
        public string $id,
        public string $username,
        public string $nickname,
        public string $bio = '',
        public ?string $bioLink = null,
        public bool $verified = false,
        public bool $private = false,
        public ?string $avatarUrl = null,
        public ?string $avatarLargeUrl = null,
        public ?int $followers = null,
        public ?int $following = null,
        public ?int $likes = null,
        public ?int $videos = null,
        public ?int $friends = null,
        public ?int $liked = null,
        public ?int $createdAt = null,
        public ?int $usernameChangedAt = null,
        public ?int $nicknameChangedAt = null,
        public ?string $region = null,
        public ?string $language = null,
        public bool $live = false,
        public bool $business = false,
        public ?string $category = null,
        public bool $organization = false,
        public bool $seller = false,
        public ?bool $favoritesPublic = null,
        public ?int $followingVisibility = null,
        public ?int $commentSetting = null,
        public ?int $duetSetting = null,
        public ?int $stitchSetting = null,
        public ?int $downloadSetting = null,
        public int $fetchedAt = 0,
    ) {}

    /**
     * The creation time: TikTok's own field when it is set, or else the time held in the top 32 bits of the
     * account id. Ids made before 2016 do not carry a time, so a result outside TikTok's lifetime is dropped.
     */
    public function created(): ?int
    {
        if ($this->createdAt !== null && $this->createdAt > 0) {
            return $this->createdAt;
        }

        if (preg_match('/^\d{1,19}$/', $this->id) !== 1) {
            return null;
        }

        $seconds = ((int) $this->id) >> 32;

        // TikTok (and musical.ly before it) started in 2014.
        return $seconds >= 1_388_534_400 && $seconds <= time() + 86_400 ? $seconds : null;
    }

    public function url(): string
    {
        return 'https://www.tiktok.com/@'.$this->username;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(...array_intersect_key($data, self::fields()));
    }

    /**
     * A made-up account for the bot simulator, which never calls TikTok.
     */
    public static function sample(string $username): self
    {
        return new self(
            id: '7699896861486760968',
            username: $username,
            nickname: 'حساب تجريبي',
            bio: 'هذا حساب تجريبي من المحاكي، ولم يُطلب شيء من تيك توك.',
            verified: true,
            followers: 12_500,
            following: 180,
            likes: 340_000,
            videos: 85,
            friends: 40,
            liked: 2_300,
            usernameChangedAt: 0,
            nicknameChangedAt: 1_793_422_522,
            region: 'BH',
            language: 'ar',
            business: true,
            category: 'Food & Drink',
            favoritesPublic: false,
            followingVisibility: 1,
            commentSetting: 0,
            duetSetting: 0,
            stitchSetting: 0,
            downloadSetting: 0,
            fetchedAt: time(),
        );
    }

    /**
     * @return array<string, null>
     */
    private static function fields(): array
    {
        $fields = [];

        foreach ((new \ReflectionClass(self::class))->getProperties() as $property) {
            $fields[$property->getName()] = null;
        }

        return $fields;
    }
}
