<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Actions;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Support\Facades\Gate;
use Tipi\Localization\Actions\UpdateLocaleContext;
use Tipi\Localization\Data\UpdateLocaleContextData;
use Tipi\Localization\Filament\Pages\LocaleContexts\Schemas\LocaleContextForm;
use Tipi\Localization\Filament\Support\LocalizationOperation;

/**
 * Edits a context of the locale contexts table. Editing a context
 * declared in configuration stores it (Localization then uses the stored
 * definition).
 */
final class EditLocaleContextAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'edit';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('tipi-filament-localization::contexts.actions.edit.label'))
            ->successNotificationTitle(__('tipi-filament-localization::contexts.actions.edit.success'))
            ->icon(Heroicon::OutlinedPencilSquare)
            ->authorize(fn (array $record): bool => Gate::allows('update', $record['model']))
            ->schema(fn (): array => LocaleContextForm::edit())
            ->fillForm(fn (array $record): array => LocaleContextForm::state($record['locales'], $record['default']))
            ->action(fn (array $record, array $data, HasTable $livewire, UpdateLocaleContext $updateContext) => LocalizationOperation::run(
                $this,
                function () use ($record, $data, $livewire, $updateContext): void {
                    $updateContext->execute($record['name'], UpdateLocaleContextData::fromArray(LocaleContextForm::data($data)));

                    $livewire->flushCachedTableRecords();
                },
            ));
    }
}
