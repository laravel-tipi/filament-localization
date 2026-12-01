<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tipi\Localization\Facades\Localization;
use Tipi\Localization\Filament\Pages\ManageLocaleContexts;
use Tipi\Localization\Filament\Resources\Locales\LocaleResource;
use Tipi\Localization\Filament\Resources\Locales\Pages\ListLocales;
use Tipi\Localization\Filament\Tests\Fixtures\CustomLocale;
use Tipi\Localization\Filament\Tests\Fixtures\CustomLocaleContext;
use Tipi\Localization\Models\Locale;
use Tipi\Localization\Policies\LocalePolicy;

/*
 | Custom models with their own tables, on another connection: the UIs
 | read and write what Localization is configured with, never the
 | package's default tables.
 */

beforeEach(function (): void {
    $this->useLocalization('database', 'database', CustomLocale::class, CustomLocaleContext::class);
    $this->actingAs($this->user(canManageLocalization: true));

    Filament::setCurrentPanel('admin');
});

it('creates the custom tables on the custom connection', function (): void {
    expect(Schema::connection('secondary')->hasTable('tipi_locales'))->toBeTrue()
        ->and(Schema::connection('secondary')->hasTable('tipi_locale_contexts'))->toBeTrue()
        ->and(Schema::connection('secondary')->hasTable('tipi_locale_context_locales'))->toBeTrue()
        ->and(Schema::hasTable('locales'))->toBeFalse()
        ->and(Schema::hasTable('locale_contexts'))->toBeFalse();
});

it('manages locales of the custom model', function (): void {
    expect(LocaleResource::getModel())->toBe(CustomLocale::class);

    Livewire::test(ListLocales::class)
        ->assertCanSeeTableRecords(CustomLocale::query()->ordered()->get(), inOrder: true)
        ->callAction('create', data: ['code' => 'de', 'name' => 'German', 'native_name' => 'Deutsch'])
        ->assertHasNoFormErrors()
        ->callAction('create', data: ['code' => 'ka', 'name' => 'Duplicate', 'native_name' => 'Duplicate'])
        ->assertHasFormErrors(['code']);

    Livewire::test(ListLocales::class)
        ->callAction(TestAction::make('activate_locale')->table(CustomLocale::query()->findOrFail('de')))
        ->assertNotified('Locale activated')
        ->call('reorderTable', ['de', 'en', 'ka', 'ru']);

    expect(DB::connection('secondary')->table('tipi_locales')->where('code', 'de')->value('is_active'))->toBeTruthy()
        ->and(Localization::locales()->all()->keys()->first())->toBe('de');
});

it('manages contexts of the custom model', function (): void {
    Livewire::test(ManageLocaleContexts::class)
        ->callAction('create', data: ['name' => 'shop', 'all_locales' => false, 'locales' => ['en', 'ka']])
        ->assertHasNoFormErrors();

    Livewire::test(ManageLocaleContexts::class)
        ->callAction('create', data: ['name' => 'shop', 'all_locales' => true])
        ->assertHasFormErrors(['name']);

    Livewire::test(ManageLocaleContexts::class)
        ->callAction(TestAction::make('edit')->table('admin'), data: ['all_locales' => true])
        ->assertNotified('Context updated')
        ->callAction(TestAction::make('delete')->table('shop'))
        ->assertNotified('Context deleted');

    expect(DB::connection('secondary')->table('tipi_locale_contexts')->pluck('name')->all())->toBe(['admin'])
        ->and(DB::connection('secondary')->table('tipi_locale_context_locales')->count())->toBe(0)
        ->and(Localization::context('admin')->includesAllLocales())->toBeTrue();
});

it('authorizes with the policy registered for the custom model', function (): void {
    Gate::policy(CustomLocale::class, CustomLocalePolicy::class);

    Livewire::test(ListLocales::class)
        ->assertActionHidden(TestAction::make('edit')->table(CustomLocale::query()->findOrFail('ka')))
        ->assertActionVisible(TestAction::make('deactivate_locale')->table(CustomLocale::query()->findOrFail('ka')));
});

final class CustomLocalePolicy extends LocalePolicy
{
    public function update(Authenticatable $user, Locale $locale): bool
    {
        return false;
    }
}
