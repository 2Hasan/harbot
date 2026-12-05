<?php

declare(strict_types=1);

namespace App\Broadcasts;

use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

/**
 * What a broadcast says (§7): the HTML text, an optional photo, and optional URL buttons. Each button sits on its own row.
 */
final readonly class BroadcastContent
{
    public const TEXT_LIMIT = 4096;

    public const CAPTION_LIMIT = 1024;

    public const BUTTON_TEXT_LIMIT = 64;

    public const MAX_BUTTONS = 8;

    /**
     * @param  list<array{text: string, url: string}>  $buttons
     */
    public function __construct(
        public string $text,
        public ?string $photoPath,
        public ?string $photoFileId,
        public array $buttons,
    ) {}

    /**
     * @param  array<array-key, mixed>  $data  The form state, or the content stored with a broadcast.
     */
    public static function fromArray(array $data): self
    {
        $buttons = [];

        foreach (is_array($data['buttons'] ?? null) ? $data['buttons'] : [] as $button) {
            if (! is_array($button)) {
                continue;
            }

            $text = is_string($button['text'] ?? null) ? trim($button['text']) : '';
            $url = is_string($button['url'] ?? null) ? trim($button['url']) : '';

            if ($text !== '' || $url !== '') {
                $buttons[] = ['text' => $text, 'url' => $url];
            }
        }

        return new self(
            text: is_string($data['text'] ?? null) ? trim($data['text']) : '',
            photoPath: is_string($data['photo_path'] ?? null) && $data['photo_path'] !== '' ? $data['photo_path'] : null,
            photoFileId: is_string($data['photo_file_id'] ?? null) && $data['photo_file_id'] !== '' ? $data['photo_file_id'] : null,
            buttons: $buttons,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'photo_path' => $this->photoPath,
            'photo_file_id' => $this->photoFileId,
            'buttons' => $this->buttons,
        ];
    }

    public function hasPhoto(): bool
    {
        return $this->photoPath !== null || $this->photoFileId !== null;
    }

    /**
     * The problem with the content, as a message for the operator, or null when it can be sent.
     */
    public function problem(): ?string
    {
        if ($this->text === '') {
            return __('broadcasts.errors.text_required');
        }

        $html = TelegramHtml::problem($this->text, $this->hasPhoto() ? self::CAPTION_LIMIT : self::TEXT_LIMIT);

        if ($html !== null) {
            return $html;
        }

        if (count($this->buttons) > self::MAX_BUTTONS) {
            return __('broadcasts.errors.too_many_buttons', ['max' => self::MAX_BUTTONS]);
        }

        foreach ($this->buttons as $button) {
            if ($button['text'] === '' || mb_strlen($button['text']) > self::BUTTON_TEXT_LIMIT) {
                return __('broadcasts.errors.button_text');
            }

            if (! self::isWebUrl($button['url'])) {
                return __('broadcasts.errors.button_url');
            }
        }

        return null;
    }

    public function markup(): ?InlineKeyboardMarkup
    {
        if ($this->buttons === []) {
            return null;
        }

        $rows = [];

        foreach ($this->buttons as $button) {
            $rows[] = [new InlineKeyboardButton($button['text'], url: $button['url'])];
        }

        $markup = new InlineKeyboardMarkup;
        $markup->inline_keyboard = $rows;

        return $markup;
    }

    private static function isWebUrl(string $url): bool
    {
        return preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
