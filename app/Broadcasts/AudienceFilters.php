<?php

declare(strict_types=1);

namespace App\Broadcasts;

/**
 * Who a broadcast reaches (§7), beyond the always-on rule that only active private chats count. Tags are matched on any:
 * a user with at least one included tag is in, and a user with an excluded tag is out.
 */
final readonly class AudienceFilters
{
    public const MAX_DAYS = 3650;

    /**
     * @param  list<int>  $includeTags
     * @param  list<int>  $excludeTags
     */
    public function __construct(
        public ?int $lastSeenDays,
        public ?string $language,
        public array $includeTags,
        public array $excludeTags,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data  The form state, or the filters stored with a broadcast.
     */
    public static function fromArray(array $data): self
    {
        $days = $data['last_seen_days'] ?? null;
        $language = is_string($data['language'] ?? null) ? strtolower(trim($data['language'])) : '';

        return new self(
            lastSeenDays: is_numeric($days) && (int) $days > 0 ? (int) $days : null,
            language: $language !== '' ? $language : null,
            includeTags: self::ids($data['include_tags'] ?? null),
            excludeTags: self::ids($data['exclude_tags'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'last_seen_days' => $this->lastSeenDays,
            'language' => $this->language,
            'include_tags' => $this->includeTags,
            'exclude_tags' => $this->excludeTags,
        ];
    }

    /**
     * The problem with the filters, as a message for the operator, or null when they are usable.
     */
    public function problem(): ?string
    {
        if ($this->lastSeenDays !== null && $this->lastSeenDays > self::MAX_DAYS) {
            return __('broadcasts.errors.days');
        }

        if ($this->language !== null && preg_match('/^[a-z]{2}(-[a-z]{2})?$/', $this->language) !== 1) {
            return __('broadcasts.errors.language');
        }

        if (array_intersect($this->includeTags, $this->excludeTags) !== []) {
            return __('broadcasts.errors.tags_overlap');
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private static function ids(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $ids = [];

        foreach ($value as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }
}
