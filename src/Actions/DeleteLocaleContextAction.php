<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Actions;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Support\Facades\Gate;
use Tipi\Localization\Actions\DeleteLocaleContext;
use Tipi\Localization\Filament\Support\LocalizationOperation;

/**
 * Deletes a context of the locale contexts table. Contexts declared in
 * configuration always exist, so the action is hidden for them.
 */
final class DeleteLocaleContextAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'delete';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('tipi-filament-localization::contexts.actions.delete.label'))
            ->successNotificationTitle(__('tipi-filament-localization::contexts.actions.delete.success'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (array $record): bool => ! $record['required'])
            ->authorize(fn (array $record): bool => Gate::allows('delete', $record['model']))
            ->action(fn (array $record, HasTable $livewire, DeleteLocaleContext $deleteContext) => LocalizationOperation::run(
                $this,
                function () use ($record, $livewire, $deleteContext): void {
                    $deleteContext->execute($record['name']);

                    $livewire->flushCachedTableRecords();
                },
            ));
    }
}
