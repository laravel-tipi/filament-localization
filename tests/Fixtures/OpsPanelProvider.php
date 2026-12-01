<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Tests\Fixtures;

use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Tipi\Localization\Filament\FilamentLocalizationPlugin;

/**
 * Locale management only, in its own navigation group, without the
 * switcher, in the "kiosk" context.
 */
final class OpsPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('ops')
            ->path('ops')
            ->login()
            ->pages([Dashboard::class])
            ->middleware(PanelMiddleware::web())
            ->authMiddleware(PanelMiddleware::auth())
            ->plugins([
                FilamentLocalizationPlugin::make()
                    ->context('kiosk')
                    ->switcher(false)
                    ->contextManagement(false)
                    ->navigationGroup('Settings'),
            ]);
    }
}
