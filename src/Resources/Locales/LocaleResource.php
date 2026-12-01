<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Resources\Locales;

use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Tipi\Localization\Filament\FilamentLocalizationPlugin;
use Tipi\Localization\Filament\Resources\Locales\Pages\ListLocales;
use Tipi\Localization\Filament\Resources\Locales\Tables\LocalesTable;
use Tipi\Localization\Filament\Support\LocalizationStorage;
use UnitEnum;

/**
 * Manages database-backed locales through Localization's actions, on the
 * configured locale model (and so its table and connection). Available
 * with the "database" locales driver only. Authorized by the policy of
 * the locale model (Localization's LocalePolicy unless the application
 * replaces it).
 */
final class LocaleResource extends Resource
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::Language;

    protected static ?string $recordTitleAttribute = 'name';

    // There is no page to open a result on, and locales are few.
    protected static bool $isGloballySearchable = false;

    protected static ?string $slug = 'locales';

    public static function getModel(): string
    {
        return LocalizationStorage::localeModel();
    }

    /**
     * Configured locales (the "config" driver) are edited in the
     * configuration, so the resource is neither listed nor reachable.
     */
    public static function canAccess(): bool
    {
        return LocalizationStorage::managesLocales() && parent::canAccess();
    }

    public static function getModelLabel(): string
    {
        return __('tipi-filament-localization::locales.model.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('tipi-filament-localization::locales.model.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('tipi-filament-localization::locales.navigation.label');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return FilamentLocalizationPlugin::currentNavigationGroup();
    }

    public static function table(Table $table): Table
    {
        return LocalesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLocales::route('/'),
        ];
    }
}
