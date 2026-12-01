<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Pages\LocaleContexts\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Tipi\Localization\Contexts\LocaleContextDefinition;
use Tipi\Localization\Facades\Localization;
use Tipi\Localization\Filament\Actions\DeleteLocaleContextAction;
use Tipi\Localization\Filament\Actions\EditLocaleContextAction;
use Tipi\Localization\Filament\Support\LocalizationStorage;
use Tipi\Localization\Models\LocaleContext;

/**
 * Lists Localization's context definitions rather than database rows:
 * contexts declared in configuration always exist, even before a row is
 * stored for them.
 *
 * Each record carries the context model the policies receive: the stored
 * row, loaded for every context in one query, or an unsaved instance for
 * a declared context that has no row yet.
 *
 * @internal
 *
 * @phpstan-type ContextRecord array{name: string, locales: list<string>|null, default: string|null, required: bool, persisted: bool, default_context: bool, model: LocaleContext}
 */
final class LocaleContextsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->records(fn (): array => self::records())
            ->columns([
                TextColumn::make('name')
                    ->label(__('tipi-filament-localization::contexts.fields.name'))
                    ->weight('medium'),
                TextColumn::make('locales')
                    ->label(__('tipi-filament-localization::contexts.fields.locales'))
                    ->state(fn (array $record): array => $record['locales'] ?? [__('tipi-filament-localization::contexts.values.all_locales')])
                    ->badge()
                    ->color(fn (array $record): string => $record['locales'] === null ? 'success' : 'gray'),
                TextColumn::make('default')
                    ->label(__('tipi-filament-localization::contexts.fields.default'))
                    ->state(fn (array $record): string => $record['default'] ?? __(
                        'tipi-filament-localization::contexts.values.global_default',
                        ['locale' => Localization::locales()->defaultCode()],
                    )),
                TextColumn::make('status')
                    ->label(__('tipi-filament-localization::contexts.fields.status'))
                    ->state(fn (array $record): array => array_values(array_filter([
                        $record['default_context'] ? 'default_context' : null,
                        $record['required'] ? 'declared' : null,
                        $record['persisted'] ? 'stored' : null,
                    ])))
                    ->formatStateUsing(fn (string $state): string => __('tipi-filament-localization::contexts.statuses.'.$state))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'default_context' ? 'success' : 'gray'),
            ])
            ->recordActions([
                EditLocaleContextAction::make(),
                DeleteLocaleContextAction::make(),
            ]);
    }

    /**
     * @return array<string, ContextRecord>
     */
    private static function records(): array
    {
        $definitions = Localization::contexts()->definitions();
        $defaultContext = LocalizationStorage::defaultContext();
        $models = self::models($definitions->filter(fn (LocaleContextDefinition $definition): bool => $definition->persisted)->keys()->all());

        return $definitions
            ->map(fn (LocaleContextDefinition $definition): array => [
                'name' => $definition->name,
                'locales' => $definition->locales,
                'default' => $definition->default,
                'required' => $definition->required,
                'persisted' => $definition->persisted,
                'default_context' => $definition->name === $defaultContext,
                'model' => $models[$definition->name] ?? self::unsavedModel($definition->name),
            ])
            ->all();
    }

    /**
     * @param  list<string>  $names
     * @return array<string, LocaleContext>
     */
    private static function models(array $names): array
    {
        if ($names === []) {
            return [];
        }

        $model = LocalizationStorage::contextModel();

        return $model::query()
            ->whereKey($names)
            ->get()
            ->keyBy(fn (Model $row): string => (string) $row->getKey())
            ->all();
    }

    private static function unsavedModel(string $name): LocaleContext
    {
        $model = LocalizationStorage::contextModel();
        $instance = new $model;

        return $instance->setAttribute($instance->getKeyName(), $name);
    }
}
