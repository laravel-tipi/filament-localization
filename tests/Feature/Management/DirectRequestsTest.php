<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Tipi\Localization\Actions\CreateLocaleContext;
use Tipi\Localization\Actions\DeactivateLocale;
use Tipi\Localization\Config\ContextsConfig;
use Tipi\Localization\Config\LocalesConfig;
use Tipi\Localization\Data\CreateLocaleContextData;
use Tipi\Localization\Facades\Localization;
use Tipi\Localization\Filament\Pages\ManageLocaleContexts;
use Tipi\Localization\Filament\Resources\Locales\Pages\ListLocales;
use Tipi\Localization\Localization as LocalizationService;
use Tipi\Localization\Models\Locale;
use Tipi\Localization\Models\LocaleContext;
use Tipi\Localization\Policies\LocaleContextPolicy;
use Tipi\Localization\Policies\LocalePolicy;

/*
 | Livewire requests written by hand, as a client could send them, against
 | the snapshot of a page loaded by an authorized user: mounting and
 | calling actions the user may not use, forging the mounted-action state,
 | calling public page methods, and replaying a snapshot after the
 | permission or the storage driver changed. Nothing may change.
 */

/**
 * The snapshot of the page component in a full panel page.
 *
 * @param  class-string  $component
 * @return array<string, mixed>
 */
function pageSnapshot(TestResponse $page, string $component): array
{
    preg_match_all('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $matches);

    foreach ($matches[1] as $encoded) {
        $snapshot = json_decode(htmlspecialchars_decode($encoded, ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);

        if ($snapshot['memo']['name'] === $component) {
            return $snapshot;
        }
    }

    throw new RuntimeException("The [{$component}] component was not rendered.");
}

/**
 * One Livewire update request, in a fresh request scope.
 *
 * @param  array<string, mixed>  $snapshot
 * @param  list<array{0: string, 1?: list<mixed>}>  $calls
 * @param  array<string, mixed>  $updates
 */
function livewireRequest(array $snapshot, array $calls, array $updates = []): TestResponse
{
    app()->forgetScopedInstances();
    Facade::clearResolvedInstance(LocalizationService::class);
    App::setLocale('en');

    return test()->postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'updates' => $updates,
            'calls' => array_map(fn (array $call): array => ['method' => $call[0], 'params' => $call[1] ?? [], 'path' => ''], $calls),
        ]],
    ], ['X-Livewire' => 'true']);
}

/**
 * The mounted-action state of a table record action, written by the
 * client instead of mountAction().
 *
 * @param  array<string, mixed>  $data
 * @return array<string, mixed>
 */
function forgedMountedAction(string $name, string $key, array $data = []): array
{
    return ['mountedActions' => [[
        'name' => $name,
        'arguments' => [],
        'context' => ['table' => true, 'recordKey' => $key],
        'data' => $data,
    ]]];
}

function storedLocale(string $code): ?Locale
{
    return Locale::query()->find($code);
}

describe('locales', function (): void {
    beforeEach(function (): void {
        resolve(DeactivateLocale::class)->execute('ru');

        $this->actingAs($this->user(canManageLocalization: true));
        $this->snapshot = pageSnapshot($this->get('/admin/locales')->assertOk(), ListLocales::class);
    });

    it('performs an allowed action from a direct request', function (): void {
        // The baseline the other tests rely on: the requests are valid.
        livewireRequest($this->snapshot, [['mountAction', ['delete_locale', [], ['table' => true, 'recordKey' => 'ru']]], ['callMountedAction']])
            ->assertOk();

        expect(storedLocale('ru'))->toBeNull();
    });

    it('rejects every request once the user may no longer view locales', function (): void {
        $this->actingAs($this->user());

        livewireRequest($this->snapshot, [['mountAction', ['delete_locale', [], ['table' => true, 'recordKey' => 'ru']]], ['callMountedAction']])
            ->assertForbidden();
        livewireRequest($this->snapshot, [['reorderTable', [['ru', 'ka', 'en']]]])
            ->assertForbidden();

        expect(storedLocale('ru'))->not->toBeNull()
            ->and(Localization::locales()->all()->keys()->all())->toBe(['en', 'ka', 'ru']);
    });

    it('rejects every request once locales are no longer stored in the database', function (): void {
        // The panel keeps working on the configured locales.
        app()->instance(LocalesConfig::class, LocalesConfig::fromArray([
            ...config('tipi.localization.locales'),
            'driver' => 'config',
        ]));

        livewireRequest($this->snapshot, [['mountAction', ['delete_locale', [], ['table' => true, 'recordKey' => 'ru']]], ['callMountedAction']])
            ->assertForbidden();
        livewireRequest($this->snapshot, [['mountAction', ['create']], ['callMountedAction']], forgedMountedAction('create', '', ['code' => 'fr', 'name' => 'French', 'native_name' => 'Français']))
            ->assertForbidden();

        expect(storedLocale('ru'))->not->toBeNull()
            ->and(storedLocale('fr'))->toBeNull();
    });

    it('does not perform an action the policy denies', function (string $action, string $code): void {
        Gate::policy(Locale::class, DenyingLocalePolicy::class);

        // Mounted through mountAction() or written directly by the client.
        livewireRequest($this->snapshot, [['mountAction', [$action, [], ['table' => true, 'recordKey' => $code]]], ['callMountedAction']]);
        livewireRequest($this->snapshot, [['callMountedAction']], forgedMountedAction($action, $code, ['name' => 'Forged', 'native_name' => 'Forged']));

        expect(storedLocale('ru'))->not->toBeNull()->is_active->toBeFalse()
            ->and(storedLocale('ka'))->name->toBe('Georgian')->is_active->toBeTrue()
            ->and(Localization::locales()->defaultCode())->toBe('en');
    })->with([
        'delete' => ['delete_locale', 'ru'],
        'activate' => ['activate_locale', 'ru'],
        'deactivate' => ['deactivate_locale', 'ka'],
        'make default' => ['make_locale_default', 'ka'],
        'edit' => ['edit', 'ka'],
    ]);

    it('does not create a locale the policy denies', function (): void {
        Gate::policy(Locale::class, DenyingLocalePolicy::class);

        $data = ['code' => 'fr', 'name' => 'French', 'native_name' => 'Français', 'text_direction' => 'ltr'];

        livewireRequest($this->snapshot, [['mountAction', ['create']], ['callMountedAction']]);
        livewireRequest($this->snapshot, [['callMountedAction']], ['mountedActions' => [['name' => 'create', 'arguments' => [], 'context' => [], 'data' => $data]]]);

        expect(storedLocale('fr'))->toBeNull();
    });

    it('does not reorder when the policy denies it', function (): void {
        Gate::policy(Locale::class, DenyingLocalePolicy::class);

        livewireRequest($this->snapshot, [['reorderTable', [['ru', 'ka', 'en']]]])->assertOk();

        expect(Localization::locales()->all()->keys()->all())->toBe(['en', 'ka', 'ru']);
    });

    it('does not perform an action hidden for the locale', function (): void {
        // en is the default and ka is active: neither can be deleted.
        livewireRequest($this->snapshot, [['callMountedAction']], forgedMountedAction('delete_locale', 'en'));
        livewireRequest($this->snapshot, [['mountAction', ['delete_locale', [], ['table' => true, 'recordKey' => 'ka']]], ['callMountedAction']]);

        expect(storedLocale('en'))->not->toBeNull()
            ->and(storedLocale('ka'))->not->toBeNull();
    });
});

describe('contexts', function (): void {
    beforeEach(function (): void {
        resolve(CreateLocaleContext::class)->execute(new CreateLocaleContextData(name: 'shop'));

        $this->actingAs($this->user(canManageLocalization: true));
        $this->snapshot = pageSnapshot($this->get('/admin/locale-contexts')->assertOk(), ManageLocaleContexts::class);
    });

    it('performs an allowed action from a direct request', function (): void {
        livewireRequest($this->snapshot, [['mountAction', ['delete', [], ['table' => true, 'recordKey' => 'shop']]], ['callMountedAction']])
            ->assertOk();

        expect(Localization::contexts()->has('shop'))->toBeFalse();
    });

    it('rejects every request once the user may no longer view contexts', function (): void {
        $this->actingAs($this->user());

        livewireRequest($this->snapshot, [['mountAction', ['delete', [], ['table' => true, 'recordKey' => 'shop']]], ['callMountedAction']])
            ->assertForbidden();

        expect(Localization::contexts()->has('shop'))->toBeTrue();
    });

    it('rejects every request once contexts are no longer stored in the database', function (): void {
        app()->instance(ContextsConfig::class, ContextsConfig::fromArray([
            ...config('tipi.localization.contexts'),
            'driver' => 'config',
        ]));

        livewireRequest($this->snapshot, [['mountAction', ['delete', [], ['table' => true, 'recordKey' => 'shop']]], ['callMountedAction']])
            ->assertForbidden();

        expect(LocaleContext::query()->find('shop'))->not->toBeNull();
    });

    it('does not perform an action the policy denies', function (): void {
        Gate::policy(LocaleContext::class, DenyingContextPolicy::class);

        livewireRequest($this->snapshot, [['mountAction', ['delete', [], ['table' => true, 'recordKey' => 'shop']]], ['callMountedAction']]);
        livewireRequest($this->snapshot, [['callMountedAction']], forgedMountedAction('delete', 'shop'));
        livewireRequest($this->snapshot, [['callMountedAction']], forgedMountedAction('edit', 'admin', ['all_locales' => true]));
        livewireRequest($this->snapshot, [['callMountedAction']], ['mountedActions' => [['name' => 'create', 'arguments' => [], 'context' => [], 'data' => ['name' => 'forged', 'all_locales' => true]]]]);

        expect(Localization::contexts()->has('shop'))->toBeTrue()
            ->and(Localization::contexts()->has('forged'))->toBeFalse()
            ->and(Localization::contexts()->definition('admin')->persisted)->toBeFalse();
    });

    it('does not delete a context declared in configuration', function (): void {
        livewireRequest($this->snapshot, [['callMountedAction']], forgedMountedAction('delete', 'admin'));
        livewireRequest($this->snapshot, [['mountAction', ['delete', [], ['table' => true, 'recordKey' => 'web']]], ['callMountedAction']]);

        expect(Localization::contexts()->has('admin'))->toBeTrue()
            ->and(Localization::contexts()->has('web'))->toBeTrue();
    });
});

final class DenyingLocalePolicy extends LocalePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return true;
    }

    protected function allows(Authenticatable $user): bool
    {
        return false;
    }
}

final class DenyingContextPolicy extends LocaleContextPolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return true;
    }

    protected function allows(Authenticatable $user): bool
    {
        return false;
    }
}
