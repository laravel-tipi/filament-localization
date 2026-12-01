<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;
use Tipi\Localization\Config\ContextsConfig;
use Tipi\Localization\Config\DatabaseConfig;
use Tipi\Localization\Config\LocalesConfig;
use Tipi\Localization\Config\LocalizationConfig;
use Tipi\Localization\Filament\FilamentLocalizationPlugin;
use Tipi\Localization\Filament\Pages\ManageLocaleContexts;
use Tipi\Localization\Filament\Resources\Locales\LocaleResource;
use Tipi\Localization\Http\Middleware\UseLocaleContext;

it('is registered on the panel under a stable id', function (): void {
    $plugin = Filament::getPanel('admin')->getPlugin('tipi-localization');

    expect($plugin)->toBeInstanceOf(FilamentLocalizationPlugin::class)
        ->and($plugin->getId())->toBe(FilamentLocalizationPlugin::ID);
});

it('runs the panel in the configured locale context', function (): void {
    expect(Filament::getPanel('admin')->getMiddleware())
        ->toContain(UseLocaleContext::with('admin'))
        ->and(Filament::getPanel('admin')->getPlugin('tipi-localization')->getContext())->toBe('admin');
});

it('uses the default context when none is configured', function (): void {
    $plugin = Filament::getPanel('app')->getPlugin('tipi-localization');

    expect(Filament::getPanel('app')->getMiddleware())->toContain(UseLocaleContext::class)
        ->and($plugin->getContext())->toBe('web');
});

it('registers the bare context middleware as Livewire persistent middleware', function (): void {
    // Livewire compares persistent middleware without parameters, so
    // "UseLocaleContext:admin" only persists when the class is registered.
    expect(app(PersistentMiddleware::class)->getPersistentMiddleware())
        ->toContain(UseLocaleContext::class)
        ->not->toContain(UseLocaleContext::with('admin'));
});

it('resolves the plugin of the current panel', function (): void {
    Filament::setCurrentPanel('admin');
    expect(FilamentLocalizationPlugin::get()->getContext())->toBe('admin');

    Filament::setCurrentPanel('app');
    expect(FilamentLocalizationPlugin::get()->getContext())->toBe('web');
});

/**
 * @return array<string, mixed>
 */
function renderHooks(Panel $panel): array
{
    return (fn (): array => $this->renderHooks)->call($panel);
}

it('adds the switcher to the configured render hook', function (): void {
    $panel = Panel::make()->id('custom');

    FilamentLocalizationPlugin::make()
        ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START)
        ->register($panel);

    expect(renderHooks($panel))->toHaveKey(PanelsRenderHook::SIDEBAR_NAV_START)
        ->not->toHaveKey(PanelsRenderHook::USER_MENU_BEFORE);

    $hook = renderHooks($panel)[PanelsRenderHook::SIDEBAR_NAV_START][0]['hook'];

    expect($hook()->getData())->toBe(['context' => 'web', 'showFlags' => true]);
});

it('can omit the switcher', function (): void {
    $panel = Panel::make()->id('custom');

    FilamentLocalizationPlugin::make()->switcher(false)->register($panel);

    expect(renderHooks($panel))->toBe([]);
});

it('registers the management UIs without reading any configuration', function (): void {
    // Filament registers plugins on every request and console command:
    // whether the UIs are available is decided when they are accessed.
    foreach ([LocalizationConfig::class, LocalesConfig::class, ContextsConfig::class, DatabaseConfig::class] as $config) {
        app()->forgetInstance($config);
        app()->singleton($config, fn () => throw new RuntimeException("[{$config}] was resolved."));
    }

    $panel = Panel::make()->id('custom');

    FilamentLocalizationPlugin::make()->context('admin')->register($panel);

    expect($panel->getResources())->toBe([LocaleResource::class])
        ->and($panel->getPages())->toBe([ManageLocaleContexts::class]);
});

it('offers no management UI for configured locales and contexts', function (): void {
    $this->actingAs($this->user(canManageLocalization: true));

    Filament::setCurrentPanel('admin');

    expect(LocaleResource::canAccess())->toBeFalse()
        ->and(ManageLocaleContexts::canAccess())->toBeFalse();

    $this->get('/admin')->assertOk()->assertDontSee('Locales')->assertDontSee('Locale contexts');
    $this->get('/admin/locales')->assertForbidden();
    $this->get('/admin/locale-contexts')->assertForbidden();
});

describe('several panels', function (): void {
    it('configures each panel independently', function (): void {
        $admin = Filament::getPanel('admin');
        $app = Filament::getPanel('app');
        $ops = Filament::getPanel('ops');

        expect($admin->getPlugin('tipi-localization'))
            ->getContext()->toBe('admin')
            ->hasSwitcher()->toBeTrue()
            ->shouldShowFlags()->toBeTrue()
            ->and($app->getPlugin('tipi-localization'))
            ->getContext()->toBe('web')
            ->shouldShowFlags()->toBeFalse()
            ->and($ops->getPlugin('tipi-localization'))
            ->getContext()->toBe('kiosk')
            ->hasSwitcher()->toBeFalse()
            ->getNavigationGroup()->toBe('Settings');

        expect($admin->getResources())->toContain(LocaleResource::class)
            ->and($admin->getPages())->toContain(ManageLocaleContexts::class)
            ->and($app->getResources())->not->toContain(LocaleResource::class)
            ->and($app->getPages())->not->toContain(ManageLocaleContexts::class)
            ->and($ops->getResources())->toContain(LocaleResource::class)
            ->and($ops->getPages())->not->toContain(ManageLocaleContexts::class);
    });

    it('runs each panel in its own context', function (): void {
        expect($this->withHeader('Accept-Language', 'ka')->get('/ops/login'))->assertHtmlLang('en')
            ->and($this->withHeader('Accept-Language', 'ka')->get('/admin/login'))->assertHtmlLang('ka');
    });

    it('uses the navigation group of the current panel', function (): void {
        Filament::setCurrentPanel('admin');
        expect(LocaleResource::getNavigationGroup())->toBe('Localization');

        Filament::setCurrentPanel('ops');
        expect(LocaleResource::getNavigationGroup())->toBe('Settings');
    });

    it('renders no switcher on a panel without it', function (): void {
        $this->actingAs($this->user())
            ->get('/ops')
            ->assertOk()
            ->assertDontSee('tipi-filament-localization-locale-switcher');
    });
});

it('exposes its configuration', function (): void {
    $plugin = FilamentLocalizationPlugin::make()
        ->context('shop')
        ->showFlags(false)
        ->navigationGroup('Settings');

    expect($plugin->getContext())->toBe('shop')
        ->and($plugin->shouldShowFlags())->toBeFalse()
        ->and($plugin->hasSwitcher())->toBeTrue()
        ->and($plugin->getRenderHook())->toBe(PanelsRenderHook::USER_MENU_BEFORE)
        ->and($plugin->getNavigationGroup())->toBe('Settings')
        ->and(FilamentLocalizationPlugin::make()->navigationGroup(null)->getNavigationGroup())->toBeNull()
        ->and(FilamentLocalizationPlugin::make()->getNavigationGroup())->toBe('Localization');
});

it('falls back to the default navigation group on panels without the plugin', function (): void {
    Filament::setCurrentPanel(Panel::make()->id('bare'));

    expect(FilamentLocalizationPlugin::currentNavigationGroup())->toBe('Localization');

    Filament::setCurrentPanel('admin');

    expect(FilamentLocalizationPlugin::currentNavigationGroup())->toBe('Localization');
});
