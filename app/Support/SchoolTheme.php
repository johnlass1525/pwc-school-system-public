<?php

namespace App\Support;

use App\Modules\Accounts\Models\SystemBranding;
use Filament\Support\Colors\Color;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Shared system branding for the panel, public screens, and printed documents. */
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

    private ?SystemBranding $settings = null;

    /** @var array<int, string>|null */
    private ?array $palette = null;

    public function settings(): SystemBranding
    {
        return $this->settings ??= (Schema::hasTable('system_branding') ? SystemBranding::query()->find(1) : null)
            ?? new SystemBranding;
    }

    /** @param array{system_name: string, primary_color: string, accent_color: string, logo_path: ?string} $data */
    public function save(array $data): void
    {
        foreach (['primary_color' => self::MAROON[500], 'accent_color' => self::GOLD] as $field => $default) {
            $color = strtolower($data[$field]);
            $data[$field] = $color === $default ? null : $color;
        }

        $this->settings = SystemBranding::query()->updateOrCreate(['id' => 1], $data);
        $this->palette = null;
    }

    public function name(): string
    {
        return $this->settings()->system_name ?? config('app.name');
    }

    public function accent(): string
    {
        return $this->settings()->accent_color ?? self::GOLD;
    }

    /** @return array<int, string> shade => oklch() for Filament */
    public function primary(): array
    {
        return $this->palette ??= $this->settings()->primary_color
            ? Color::generatePalette($this->settings()->primary_color)
            : array_map(Color::convertToOklch(...), self::MAROON);
    }

    public function shade(int $level, ?string $fallback = null): string
    {
        return $this->settings()->primary_color
            ? Color::convertToHex($this->primary()[$level])
            : ($fallback ?? self::MAROON[$level]);
    }

    public function logoUrl(): string
    {
        $path = $this->uploadedLogo();

        return $path ? url('storage', explode('/', $path)) : asset('images/school-logo.png');
    }

    public function logoPath(): ?string
    {
        $path = $this->uploadedLogo();
        $file = $path ? Storage::disk('public')->path($path) : config('school.logo_path');

        return is_file($file) ? $file : null;
    }

    private function uploadedLogo(): ?string
    {
        $path = $this->settings()->logo_path;

        return $path && dirname($path) === SystemBranding::DIRECTORY && Storage::disk('public')->exists($path) ? $path : null;
    }
}
