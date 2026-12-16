<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Pages\LocaleContexts\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Tipi\Localization\Facades\Localization;
use Tipi\Localization\Rules\LocaleContextRules;
use Tipi\Support\Locale;

/**
 * Locale context form fields, validated with Localization's
 * LocaleContextRules so errors appear on the fields. The context
 * invariants (a context without the global default names its own
 * default, the default is an active member, ...) are Localization's: its actions enforce them
 * and their messages are shown as notifications.
 *
 * @internal
 */
final class LocaleContextForm
{
    /**
     * @return list<Component>
     */
    public static function create(): array
    {
        return [
            TextInput::make('name')
                ->label(__('tipi-filament-localization::contexts.fields.name'))
                ->helperText(__('tipi-filament-localization::contexts.helpers.name'))
                ->required()
                ->rules(LocaleContextRules::create()['name']),
            ...self::edit(),
        ];
    }

    /**
     * @return list<Component>
     */
    public static function edit(): array
    {
        $rules = LocaleContextRules::update();

        return [
            Toggle::make('all_locales')
                ->label(__('tipi-filament-localization::contexts.fields.all_locales'))
                ->helperText(__('tipi-filament-localization::contexts.helpers.all_locales'))
                ->live(),
            Select::make('locales')
                ->label(__('tipi-filament-localization::contexts.fields.locales'))
                ->helperText(fn (): string => __(
                    'tipi-filament-localization::contexts.helpers.locales',
                    ['locale' => Localization::locales()->defaultCode()],
                ))
                ->multiple()
                ->options(fn (): array => self::options(Localization::locales()->all()))
                ->required(fn (Get $get): bool => ! $get('all_locales'))
                ->hidden(fn (Get $get): bool => (bool) $get('all_locales'))
                ->rules($rules['locales'])
                ->nestedRecursiveRules($rules['locales.*'])
                ->live(),
            Select::make('default')
                ->label(__('tipi-filament-localization::contexts.fields.default'))
                ->helperText(__('tipi-filament-localization::contexts.helpers.default'))
                ->placeholder(fn (): string => __(
                    'tipi-filament-localization::contexts.values.global_default',
                    ['locale' => Localization::locales()->defaultCode()],
                ))
                // Only the chosen active locales can be picked.
                ->options(function (Get $get): array {
                    $locales = Localization::locales()->active();

                    return self::options($get('all_locales') ? $locales : $locales->only((array) $get('locales')));
                })
                ->rules($rules['default']),
        ];
    }

    /**
     * The form state as the input of Localization's context DTOs
     * (CreateLocaleContextData, UpdateLocaleContextData).
     *
     * @param  array<string, mixed>  $state
     * @return array{locales: '*'|list<mixed>, default: mixed}
     */
    public static function data(array $state): array
    {
        return [
            'locales' => ($state['all_locales'] ?? false) ? '*' : array_values((array) ($state['locales'] ?? [])),
            'default' => filled($state['default'] ?? null) ? $state['default'] : null,
        ];
    }

    /**
     * The form state of a context definition. Every active locale (null)
     * preselects the global default locale for when the toggle is off.
     *
     * @param  list<string>|null  $locales
     * @return array<string, mixed>
     */
    public static function state(?array $locales, ?string $default): array
    {
        return [
            'all_locales' => $locales === null,
            'locales' => $locales ?? [Localization::locales()->defaultCode()],
            'default' => $default,
        ];
    }

    /**
     * @param  Collection<string, Locale>  $locales
     * @return array<string, string>
     */
    private static function options(Collection $locales): array
    {
        return $locales->map(fn (Locale $locale): string => $locale->isActive()
            ? "{$locale->nativeName} ({$locale->code})"
            : "{$locale->nativeName} ({$locale->code}) – ".__('tipi-filament-localization::locales.statuses.inactive'),
        )->all();
    }
}
