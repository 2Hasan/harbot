<?php

declare(strict_types=1);

namespace App\Conversations;

use App\Enums\MessageType;

/**
 * What one message keeps of its content: its kind, its text or caption, and the file id of any media (§5).
 */
final readonly class StoredContent
{
    public function __construct(
        public MessageType $type,
        public ?string $text,
        public ?string $fileId,
    ) {}
}
