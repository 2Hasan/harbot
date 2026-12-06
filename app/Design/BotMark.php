<?php

declare(strict_types=1);

namespace App\Design;

/**
 * The generated mark of a bot (§12, "Signature element").
 *
 * A 5×5 grid drawn in the square-Kufic style: the left half is chosen from the telegram id and mirrored,
 * so every mark is symmetric and stable. One cell is picked as the accent. The mark is the same every
 * time for the same telegram id, and it does not change when the username changes (D-014).
 */
class BotMark
{
    private const SIZE = 5;

    public static function svg(int $telegramId, string $ink = '#1D2B2A', string $surface = '#F8FAF7', string $accent = '#A8761F'): string
    {
        $digest = hash('sha256', 'harbot-mark:'.$telegramId, true);
        $bits = unpack('C*', $digest) ?: [];

        // Columns 0 to 2 (3 columns) are chosen from the digest, then mirrored to 4 and 3.
        $cells = [];
        $bitIndex = 0;
        for ($row = 0; $row < self::SIZE; $row++) {
            for ($col = 0; $col < 3; $col++) {
                $byte = $bits[($bitIndex >> 3) + 1] ?? 0;
                $on = (($byte >> ($bitIndex & 7)) & 1) === 1;
                $cells[$row][$col] = $on;
                $cells[$row][self::SIZE - 1 - $col] = $on;
                $bitIndex++;
            }
        }

        // The accent cell is always one of the lit cells in the centre column, so it is never blank.
        $accentRow = ($bits[1] ?? 0) % self::SIZE;
        $cells[$accentRow][2] = true;

        $rects = [];
        for ($row = 0; $row < self::SIZE; $row++) {
            for ($col = 0; $col < self::SIZE; $col++) {
                if (! ($cells[$row][$col] ?? false)) {
                    continue;
                }
                $fill = ($row === $accentRow && $col === 2) ? $accent : $ink;
                $rects[] = sprintf('<rect x="%d" y="%d" width="1" height="1" fill="%s"/>', $col, $row, $fill);
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" role="img" aria-label="%4$s"><rect width="%1$d" height="%1$d" fill="%2$s"/>%3$s</svg>',
            self::SIZE,
            $surface,
            implode('', $rects),
            __('app.bot_mark_label'),
        );
    }

    /**
     * The mark as an image source, for an <img> tag or a table cell. Used when a bot has no profile photo.
     */
    public static function dataUri(int $telegramId): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($telegramId));
    }
}
