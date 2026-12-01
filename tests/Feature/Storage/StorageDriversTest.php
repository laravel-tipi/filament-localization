<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tipi\Localization\Facades\Localization;
use Tipi\Localization\Filament\Pages\ManageLocaleContexts;
use Tipi\Localization\Filament\Resources\Locales\LocaleResource;
use Tipi\Localization\Filament\Resources\Locales\Pages\ListLocales;
use Tipi\Localization\Models\Locale;

/*
 | Every combination of Localization's locales and contexts drivers: the
 | panels, the switcher and the management UIs that each one offers.
 */

dataset('drivers', [
    'config locales, config contexts' => ['config', 'config'],
    'config locales, database contexts' => ['config', 'database'],
    'database locales, config contexts' => ['database', 'config'],
    'database locales, database contexts' => ['database', 'database'],
]);

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

it('creates only the tables of the database drivers, through DB Schema', function (string $locales, string $contexts): void {
    $this->useLocalization($locales, $contexts);

    expect(Schema::hasTable('locales'))->toBe($locales === 'database')
        ->and(Schema::hasTable('locale_contexts'))->toBe($contexts === 'database')
        ->and(Schema::hasTable('locale_context_locales'))->toBe($contexts === 'database');
})->with('drivers');

it('serves the panel in its context', function (string $locales, string $contexts): void {
    $this->useLocalization($locales, $contexts);

    $this->withCookie('locale_admin', 'ka')
        ->actingAs($this->user())
        ->get('/admin')
        ->assertOk()
        ->assertHtmlLang('ka')
        ->assertSee('ქართული')
        ->assertDontSee('Русский');
})->with('drivers');

it('offers the management UIs of the database drivers only', function (string $locales, string $contexts): void {
    $this->useLocalization($locales, $contexts);
    $this->actingAs($this->user(canManageLocalization: true));

    expect(LocaleResource::canAccess())->toBe($locales === 'database')
        ->and(ManageLocaleContexts::canAccess())->toBe($contexts === 'database');

    $this->get('/admin/locales')->assertStatus($locales === 'database' ? 200 : 403);
    $this->get('/admin/locale-contexts')->assertStatus($contexts === 'database' ? 200 : 403);

    $navigation = $this->get('/admin')->assertOk();

    $locales === 'database' ? $navigation->assertSee('/admin/locales') : $navigation->assertDontSee('/admin/locales');
    $contexts === 'database' ? $navigation->assertSee('/admin/locale-contexts') : $navigation->assertDontSee('/admin/locale-contexts');
})->with('drivers');

it('manages database locales', function (string $contexts): void {
    $this->useLocalization('database', $contexts);
    $this->actingAs($this->user(canManageLocalization: true));

    Livewire::test(ListLocales::class)
        ->callAction('create', data: ['code' => 'de', 'name' => 'German', 'native_name' => 'Deutsch', 'active' => true])
        ->assertHasNoFormErrors()
        ->assertNotified('Locale created');

    expect(Localization::context('web')->supports('de'))->toBeTrue()
        ->and(Localization::context('admin')->supports('de'))->toBeFalse();
})->with(['config contexts' => 'config', 'database contexts' => 'database']);

it('changes the default locale as the contexts driver allows', function (string $contexts): void {
    $this->useLocalization('database', $contexts);
    $this->actingAs($this->user(canManageLocalization: true));

    // "kiosk" only has en: a stored context gets the new default added,
    // a configured context must be changed in the configuration first.
    Livewire::test(ListLocales::class)
        ->callAction(TestAction::make('make_locale_default')->table(Locale::query()->findOrFail('ka')))
        ->assertNotified($contexts === 'database' ? 'Default locale updated' : 'The operation could not be completed');

    expect(Localization::locales()->defaultCode())->toBe($contexts === 'database' ? 'ka' : 'en');
})->with(['config contexts' => 'config', 'database contexts' => 'database']);

it('manages database contexts', function (string $locales): void {
    $this->useLocalization($locales, 'database');
    $this->actingAs($this->user(canManageLocalization: true));

    Livewire::test(ManageLocaleContexts::class)
        ->callAction('create', data: ['name' => 'shop', 'all_locales' => false, 'locales' => ['en', 'ru'], 'default' => 'ru'])
        ->assertHasNoFormErrors()
        ->assertNotified('Context created')
        ->callAction(TestAction::make('edit')->table('kiosk'), data: ['all_locales' => false, 'locales' => ['en', 'ka']])
        ->assertNotified('Context updated');

    expect(Localization::context('shop')->codes())->toBe(['en', 'ru'])
        ->and(Localization::context('shop')->defaultCode())->toBe('ru')
        ->and(Localization::context('kiosk')->codes())->toBe(['en', 'ka']);
})->with(['config locales' => 'config', 'database locales' => 'database']);
