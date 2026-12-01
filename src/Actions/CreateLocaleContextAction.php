<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Actions;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Support\Facades\Gate;
use Tipi\Localization\Actions\CreateLocaleContext;
use Tipi\Localization\Data\CreateLocaleContextData;
use Tipi\Localization\Filament\Pages\LocaleContexts\Schemas\LocaleContextForm;
use Tipi\Localization\Filament\Support\LocalizationOperation;
use Tipi\Localization\Filament\Support\LocalizationStorage;

final class CreateLocaleContextAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'create';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('tipi-filament-localization::contexts.actions.create.label'))
            ->modalHeading(__('tipi-filament-localization::contexts.actions.create.label'))
            ->successNotificationTitle(__('tipi-filament-localization::contexts.actions.create.success'))
            ->icon(Heroicon::OutlinedPlus)
            ->authorize(fn (): bool => Gate::allows('create', LocalizationStorage::contextModel()))
            ->schema(fn (): array => LocaleContextForm::create())
            // fillForm() replaces the field defaults.
            ->fillForm(fn (): array => LocaleContextForm::state(null, null))
            ->action(fn (array $data, HasTable $livewire, CreateLocaleContext $createContext) => LocalizationOperation::run(
                $this,
                function () use ($data, $livewire, $createContext): void {
                    $createContext->execute(CreateLocaleContextData::fromArray([
                        'name' => $data['name'] ?? null,
                        ...LocaleContextForm::data($data),
                    ]));

                    $livewire->flushCachedTableRecords();
                },
            ));
    }
}
