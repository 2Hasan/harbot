<?php

declare(strict_types=1);

namespace App\Design;

/**
 * The panel's colors as Filament shades (§12, Color). Shades 500 and 600 carry white text and 400 carries dark text, all at
 * WCAG AA, so no button can end up with text that is hard to read. The theme's CSS variables hold the same base colors.
 */
final class Palette
{
    public const SAFFRON = [
        50 => '#FBF7EE', 100 => '#F5ECD6', 200 => '#EBD8AC', 300 => '#DFC07C', 400 => '#D4A24C', 500 => '#9A6C1C',
        600 => '#8F6419', 700 => '#765215', 800 => '#5E4111', 900 => '#4A330E', 950 => '#2C1E08',
    ];

    public const SUCCESS = [
        50 => '#EFF7F2', 100 => '#D9ECE1', 200 => '#B3D9C3', 300 => '#8AC4A3', 400 => '#5FB388', 500 => '#35825A',
        600 => '#2F7550', 700 => '#265F41', 800 => '#1F4C35', 900 => '#193D2B', 950 => '#0E231A',
    ];

    public const WARNING = [
        50 => '#FCF5EA', 100 => '#F8E7CB', 200 => '#F0CF98', 300 => '#E8B86A', 400 => '#E0A24A', 500 => '#A96506',
        600 => '#A35F00', 700 => '#834D02', 800 => '#683E05', 900 => '#523207', 950 => '#2F1C03',
    ];

    public const DANGER = [
        50 => '#FCF1F0', 100 => '#F8DEDC', 200 => '#F0BDB9', 300 => '#EA9A93', 400 => '#E5796F', 500 => '#C33A2F',
        600 => '#B02A20', 700 => '#8F231B', 800 => '#721E18', 900 => '#5A1A15', 950 => '#330D0A',
    ];

    public const MINERAL = [
        50 => '#F8FAF7', 100 => '#EDF0EC', 200 => '#E2E8E3', 300 => '#CDD5CF', 400 => '#9AA8A4', 500 => '#5B6B68',
        600 => '#46554F', 700 => '#2C3A38', 800 => '#1F2C2A', 900 => '#1B2726', 950 => '#141E1D',
    ];

    /** Chart series. Each one stands out on both the light and the dark surface. */
    public const CHART_MAIN = '#A8761F';

    public const CHART_SECOND = '#7A8C88';

    public const CHART_ERROR = '#C8453A';
}
