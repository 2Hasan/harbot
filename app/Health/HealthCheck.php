<?php

declare(strict_types=1);

namespace App\Health;

use App\Enums\HealthStatus;

/**
 * One result of a health check (§8): what was checked, its state, and what the state means in words.
 */
final readonly class HealthCheck
{
    public function __construct(
        public string $key,
        public string $label,
        public HealthStatus $status,
        public string $detail,
    ) {}

    /**
     * @return array{key: string, label: string, status: string, detail: string}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'status' => $this->status->value,
            'detail' => $this->detail,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: is_string($data['key'] ?? null) ? $data['key'] : '',
            label: is_string($data['label'] ?? null) ? $data['label'] : '',
            status: HealthStatus::tryFrom(is_string($data['status'] ?? null) ? $data['status'] : '') ?? HealthStatus::Fail,
            detail: is_string($data['detail'] ?? null) ? $data['detail'] : '',
        );
    }
}
