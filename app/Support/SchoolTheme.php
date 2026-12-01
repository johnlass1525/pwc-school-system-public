<?php

namespace App\Support;

use Filament\Support\Colors\Color;

/** PWC school colors (from the seal): maroon as the main color, warm gray for surfaces and text. */
final class SchoolTheme
{
    /** @var array<int, string> */
    public const MAROON = [
        50 => '#fdf2f4', 100 => '#fbe4e8', 200 => '#f5c6cf', 300 => '#eb9cab',
        400 => '#d9667d', 500 => '#c03d58', 600 => '#9f2a43', 700 => '#842138',
        800 => '#6e1d30', 900 => '#5c1a2a', 950 => '#340a14',
    ];

    /** Gold accent from the seal (borders, small highlights). */
    public const GOLD = '#c9a227';

    /** @return array<int, string> shade => oklch() for Filament */
    public static function maroon(): array
    {
        return array_map(fn (string $hex) => Color::convertToOklch($hex), self::MAROON);
    }

    /** @return array<int, string> */
    public static function gray(): array
    {
        return Color::Stone;
    }
}
