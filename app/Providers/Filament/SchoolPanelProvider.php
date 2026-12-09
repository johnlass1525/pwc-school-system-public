<?php

namespace App\Providers\Filament;

use App\Support\SchoolTheme;
use Filament\Enums\ThemeMode;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;

abstract class SchoolPanelProvider extends PanelProvider
{
    protected function schoolPanel(Panel $panel): Panel
    {
        return $panel
            ->brandName(fn (): string => app(SchoolTheme::class)->name())
            ->brandLogo(fn (): Htmlable => view('filament.branding-logo'))
            ->favicon(fn (): string => app(SchoolTheme::class)->logoUrl())
            ->colors(fn (): array => [
                'primary' => app(SchoolTheme::class)->primary(),
                'gray' => Color::Stone,
                'info' => Color::Slate,
            ])
            ->defaultThemeMode(ThemeMode::Light)
            ->sidebarWidth('15rem')
            ->sidebarCollapsibleOnDesktop()
            ->collapsibleNavigationGroups()
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.compact-theme'));
    }
}
