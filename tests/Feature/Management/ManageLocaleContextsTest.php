<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tipi\Localization\Actions\CreateLocaleContext;
use Tipi\Localization\Actions\UpdateLocaleContext;
use Tipi\Localization\Data\CreateLocaleContextData;
use Tipi\Localization\Data\UpdateLocaleContextData;
use Tipi\Localization\Facades\Localization;
use Tipi\Localization\Filament\Pages\ManageLocaleContexts;
use Tipi\Localization\LocaleContexts;
use Tipi\Localization\Models\LocaleContext;
use Tipi\Localization\Policies\LocaleContextPolicy;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
});

function contextAction(string $name, string $context): TestAction
{
    return TestAction::make($name)->table($context);
}

it('is registered for database-driven contexts', function (): void {
    expect(Filament::getPanel('admin')->getPages())->toContain(ManageLocaleContexts::class)
        ->and(Filament::getPanel('app')->getPages())->not->toContain(ManageLocaleContexts::class);
});

it('requires the manage-localization ability', function (): void {
    $this->actingAs($this->user())->get('/admin/locale-contexts')->assertForbidden();
    $this->actingAs($this->user(canManageLocalization: true))->get('/admin/locale-contexts')->assertOk();
});

describe('with access', function (): void {
    beforeEach(function (): void {
        $this->actingAs($this->user(canManageLocalization: true));
    });

    it('lists declared contexts before any row is stored', function (): void {
        Livewire::test(ManageLocaleContexts::class)
            ->assertCanSeeTableRecords(['web', 'admin', 'kiosk'])
            ->assertSee('All active locales')
            ->assertSee('Global default (en)')
            ->assertSee('Declared in config')
            ->assertSee('Default context');
    });

    it('creates a context', function (): void {
        Livewire::test(ManageLocaleContexts::class)
            ->callAction('create', data: [
                'name' => 'shop',
                'all_locales' => false,
                'locales' => ['en', 'ka'],
                'default' => 'ka',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Context created')
            ->assertCanSeeTableRecords(['shop']);

        $definition = Localization::contexts()->definition('shop');

        expect($definition->locales)->toBe(['en', 'ka'])
            ->and($definition->default)->toBe('ka')
            ->and($definition->required)->toBeFalse();
    });

    it('preselects the global default locale', function (): void {
        Livewire::test(ManageLocaleContexts::class)
            ->mountAction('create')
            ->assertSchemaStateSet(['all_locales' => true, 'locales' => ['en'], 'default' => null]);
    });

    it('reports the context rules of Localization instead of changing the input', function (): void {
        // Localization requires the global default in every context.
        Livewire::test(ManageLocaleContexts::class)
            ->callAction('create', data: [
                'name' => 'shop',
                'all_locales' => false,
                'locales' => ['ka'],
            ])
            ->assertNotified()
            ->assertActionHalted('create');

        expect(Localization::contexts()->has('shop'))->toBeFalse();
    });

    it('creates a context with every active locale', function (): void {
        Livewire::test(ManageLocaleContexts::class)
            ->callAction('create', data: ['name' => 'api', 'all_locales' => true])
            ->assertHasNoFormErrors();

        expect(Localization::context('api')->includesAllLocales())->toBeTrue()
            ->and(Localization::context('api')->defaultCode())->toBe('en');
    });

    it('validates the context name', function (string $name): void {
        Livewire::test(ManageLocaleContexts::class)
            ->callAction('create', data: ['name' => $name, 'all_locales' => true])
            ->assertHasFormErrors(['name']);
    })->with(['declared' => 'admin', 'malformed' => 'Not Valid', 'empty' => '']);

    it('stores a declared context on its first edit', function (): void {
        Livewire::test(ManageLocaleContexts::class)
            ->mountAction(contextAction('edit', 'admin'))
            ->assertSchemaStateSet(['all_locales' => false, 'locales' => ['en', 'ka'], 'default' => 'en'])
            ->fillForm(['locales' => ['en', 'ka', 'ru'], 'default' => 'ru'])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Context updated')
            ->assertSee('Stored');

        $definition = Localization::contexts()->definition('admin');

        expect($definition->persisted)->toBeTrue()
            ->and($definition->required)->toBeTrue()
            ->and(Localization::context('admin')->codes())->toBe(['en', 'ka', 'ru'])
            ->and(Localization::context('admin')->defaultCode())->toBe('ru');
    });

    it('only offers a default among the chosen locales', function (): void {
        Livewire::test(ManageLocaleContexts::class)
            ->callAction(contextAction('edit', 'admin'), data: ['all_locales' => false, 'locales' => ['en'], 'default' => 'ka'])
            ->assertHasFormErrors(['default']);

        expect(Localization::contexts()->definition('admin')->persisted)->toBeFalse();
    });

    it('only deletes contexts that are not declared in config', function (): void {
        resolve(CreateLocaleContext::class)->execute(new CreateLocaleContextData(name: 'shop'));

        Livewire::test(ManageLocaleContexts::class)
            ->assertActionHidden(contextAction('delete', 'admin'))
            ->assertActionHidden(contextAction('delete', 'web'))
            ->assertActionVisible(contextAction('delete', 'shop'))
            ->callAction(contextAction('delete', 'shop'))
            ->assertNotified('Context deleted')
            ->assertCanNotSeeTableRecords(['shop']);

        expect(Localization::contexts()->has('shop'))->toBeFalse();
    });
});

describe('authorization', function (): void {
    it('uses the policy of the context model', function (): void {
        $this->actingAs($this->user(canManageLocalization: true));
        resolve(CreateLocaleContext::class)->execute(new CreateLocaleContextData(name: 'shop'));

        Gate::policy(LocaleContext::class, ReadOnlyContextPolicy::class);

        Livewire::test(ManageLocaleContexts::class)
            ->assertActionHidden('create')
            ->assertActionHidden(contextAction('edit', 'admin'))
            ->assertActionHidden(contextAction('delete', 'shop'));
    });

    it('passes the stored row, or a new instance for a declared context, to the policy', function (): void {
        $this->actingAs($this->user(canManageLocalization: true));
        resolve(CreateLocaleContext::class)->execute(new CreateLocaleContextData(name: 'shop', locales: ['en', 'ka'], default: 'ka'));

        Gate::policy(LocaleContext::class, ReadOnlyContextPolicy::class);
        ReadOnlyContextPolicy::$seen = [];

        Livewire::test(ManageLocaleContexts::class)
            ->assertActionHidden(contextAction('edit', 'shop'))
            ->assertActionHidden(contextAction('edit', 'web'));

        expect(ReadOnlyContextPolicy::$seen['shop'])->toBe(['exists' => true, 'default_locale' => 'ka'])
            ->and(ReadOnlyContextPolicy::$seen['web'])->toBe(['exists' => false, 'default_locale' => null]);
    });

    it('can be denied by the policy', function (): void {
        $this->actingAs($this->user(canManageLocalization: true));

        Gate::policy(LocaleContext::class, ReadOnlyContextPolicy::class);
        ReadOnlyContextPolicy::$viewAny = false;

        try {
            $this->get('/admin/locale-contexts')->assertForbidden();
        } finally {
            ReadOnlyContextPolicy::$viewAny = true;
        }
    });
});

it('loads the contexts in a constant number of queries', function (): void {
    $this->actingAs($this->user(canManageLocalization: true));

    $queries = function (): int {
        resolve(LocaleContexts::class)->flush();
        DB::flushQueryLog();
        DB::enableQueryLog();

        Livewire::test(ManageLocaleContexts::class);

        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    resolve(CreateLocaleContext::class)->execute(new CreateLocaleContextData(name: 'shop'));
    $one = $queries();

    foreach (['api', 'mobile', 'partners', 'print'] as $name) {
        resolve(CreateLocaleContext::class)->execute(new CreateLocaleContextData(name: $name, locales: ['en', 'ru']));
    }

    resolve(UpdateLocaleContext::class)->execute('admin', new UpdateLocaleContextData(locales: ['en', 'ka']));

    expect($queries())->toBe($one);
});

final class ReadOnlyContextPolicy extends LocaleContextPolicy
{
    public static bool $viewAny = true;

    /** @var array<string, array{exists: bool, default_locale: ?string}> */
    public static array $seen = [];

    public function viewAny(Authenticatable $user): bool
    {
        return self::$viewAny;
    }

    public function create(Authenticatable $user): bool
    {
        return false;
    }

    public function update(Authenticatable $user, LocaleContext $context): bool
    {
        self::$seen[$context->name] = ['exists' => $context->exists, 'default_locale' => $context->default_locale];

        return false;
    }

    public function delete(Authenticatable $user, LocaleContext $context): bool
    {
        return false;
    }
}
