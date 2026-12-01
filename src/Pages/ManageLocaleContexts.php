<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Tipi\Localization\Filament\Actions\CreateLocaleContextAction;
use Tipi\Localization\Filament\FilamentLocalizationPlugin;
use Tipi\Localization\Filament\Pages\LocaleContexts\Tables\LocaleContextsTable;
use Tipi\Localization\Filament\Support\LocalizationStorage;
use UnitEnum;

/**
 * Manages database-backed locale contexts through Localization's actions,
 * on the configured context model. Available with the "database"
 * contexts driver only. Authorized by the policy of the context model
 * (Localization's LocaleContextPolicy unless the application replaces it).
 */
final class ManageLocaleContexts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $slug = 'locale-contexts';

    /**
     * Configured contexts (the "config" driver) are edited in the
     * configuration, so the page is neither listed nor reachable.
     */
    public static function canAccess(): bool
    {
        return LocalizationStorage::managesContexts()
            && Gate::allows('viewAny', LocalizationStorage::contextModel());
    }

    public static function getNavigationLabel(): string
    {
        return __('tipi-filament-localization::contexts.navigation.label');
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return FilamentLocalizationPlugin::currentNavigationGroup();
    }

    public function getTitle(): string
    {
        return __('tipi-filament-localization::contexts.title');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return LocaleContextsTable::configure($table);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateLocaleContextAction::make(),
        ];
    }
}
