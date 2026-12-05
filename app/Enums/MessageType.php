<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kind of content a message holds (§5). Media keeps its kind and file id, never the file itself.
 */
enum MessageType: string
{
    case Text = 'text';
    case Callback = 'callback';
    case Photo = 'photo';
    case Video = 'video';
    case Animation = 'animation';
    case Audio = 'audio';
    case Voice = 'voice';
    case Document = 'document';
    case Sticker = 'sticker';
    case VideoNote = 'video_note';
    case Contact = 'contact';
    case Location = 'location';
    case Poll = 'poll';
    case Other = 'other';

    public function label(): string
    {
        $label = __('users.types.'.$this->value);

        return is_string($label) ? $label : $this->value;
    }

    public function isMedia(): bool
    {
        return ! in_array($this, [self::Text, self::Callback], true);
    }
}
