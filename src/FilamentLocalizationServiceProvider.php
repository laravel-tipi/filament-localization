<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Routing\Router;
use Livewire\Livewire;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Tipi\Localization\Filament\Livewire\LocaleSwitcher;
use Tipi\Localization\Http\Middleware\UseLocaleContext;

/**
 * The package has no configuration of its own: everything that belongs
 * to a panel is configured on FilamentLocalizationPlugin, and storage
 * (drivers, models, tables, connections) is Localization's.
 *
 * Nothing here resolves a Localization service, so requests outside
 * Filament panels never load or query anything of this package.
 */
final class FilamentLocalizationServiceProvider extends PackageServiceProvider
{
    public const string NAMESPACE = 'tipi-filament-localization';

    public function configurePackage(Package $package): void
    {
        // The name is also the view and translation namespace and the
        // prefix of the publish tags (tipi-filament-localization-views,
        // tipi-filament-localization-translations).
        $package
            ->name(self::NAMESPACE)
            ->hasViews()
            ->hasTranslations();
    }

    public function packageBooted(): void
    {
        Livewire::component(self::NAMESPACE.'-locale-switcher', LocaleSwitcher::class);

        $this->callAfterResolving(Router::class, $this->prioritizeContextMiddleware(...));
    }

    /**
     * Filament registers a plugin's middleware when ->plugins() is called,
     * which can be before the panel's own ->middleware([...]) list. The
     * context middleware reads the (encrypted) preference cookie, so it
     * must run after EncryptCookies. A middleware priority entry makes
     * Laravel sort it there, whatever the registration order.
     */
    private function prioritizeContextMiddleware(Router $router): void
    {
        $priority = $router->middlewarePriority;

        if (in_array(UseLocaleContext::class, $priority, true)) {
            return;
        }

        $index = array_search(EncryptCookies::class, $priority, true);

        if ($index === false) {
            return;
        }

        array_splice($priority, $index + 1, 0, [UseLocaleContext::class]);

        $router->middlewarePriority = $priority;
    }
}
