<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Support;

use Tipi\Localization\Config\ContextsConfig;
use Tipi\Localization\Config\DatabaseConfig;
use Tipi\Localization\Config\LocalesConfig;
use Tipi\Localization\Enums\StorageDriver;
use Tipi\Localization\Models\Locale;
use Tipi\Localization\Models\LocaleContext;

/**
 * The only place that reads Localization's configuration objects. Every
 * method resolves them when called, never while the application boots:
 * Filament builds its panels (and registers this package's plugin) on
 * every request and console command, which must not validate or load
 * anything of Localization.
 *
 * @internal
 */
final class LocalizationStorage
{
    /**
     * Whether locales are managed at runtime ("database" locales driver).
     */
    public static function managesLocales(): bool
    {
        return resolve(LocalesConfig::class)->driver === StorageDriver::Database;
    }

    /**
     * Whether contexts are managed at runtime ("database" contexts driver).
     */
    public static function managesContexts(): bool
    {
        return resolve(ContextsConfig::class)->driver === StorageDriver::Database;
    }

    /**
     * @return class-string<Locale>
     */
    public static function localeModel(): string
    {
        return resolve(DatabaseConfig::class)->localeModel;
    }

    /**
     * @return class-string<LocaleContext>
     */
    public static function contextModel(): string
    {
        return resolve(DatabaseConfig::class)->contextModel;
    }

    /**
     * The name of the context used when a panel does not name one.
     */
    public static function defaultContext(): string
    {
        return resolve(ContextsConfig::class)->default;
    }
}
