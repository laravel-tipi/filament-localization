# Changelog

## 0.3.0

Requires `laravel-tipi/localization` ^0.3.0, whose configuration moved to `config/tipi/localization.php` and whose tables are declared with `laravel-tipi/db-schema` instead of published migrations. See "Upgrading from 0.2" below.

### Added
- `CreateLocaleContextAction`, `EditLocaleContextAction` and `DeleteLocaleContextAction`. Every management action is now a class, so Filament's `configureUsing()` can change any of them.
- Tests on every combination of storage drivers, on custom models, tables and connections, and on custom policies.
- Tests on several panels with independent plugin configuration.
- Tests in a real application with `config:cache` and `route:cache`.
- Tests of Livewire requests written by hand: forbidden, denied or hidden actions, forged mounted-action state, and requests replayed after a permission or storage driver changed.
- CI on SQLite, SQLite 3.37, MySQL 8.4 and PostgreSQL 15 and 18, with `composer audit`. Skipped tests fail the build.

### Changed
- Uses Localization's configuration objects (`LocalesConfig`, `ContextsConfig`, `DatabaseConfig`) instead of the removed flat `LocalizationConfig` properties. All reads go through one internal class.
- Registering the plugin reads no configuration. The locale resource and the contexts page are registered whenever their management is enabled, and each checks Localization's storage driver when accessed, on every Livewire request.
- With the `config` driver, the management UIs are hidden from the navigation and their pages are forbidden. Before, they were not registered.
- Filament registers plugins on every request and console command. As a result, an invalid Localization configuration no longer breaks console commands through the plugin, and with cached routes, ordinary requests load and query nothing of Localization.
- The service provider extends Spatie's `PackageServiceProvider`. View and translation namespaces and publish tags are unchanged.
- The contexts page no longer adds the global default locale to a context's locales. Localization's rule is shown as a notification, and the form keeps the input. New contexts start with the global default selected.
- The context policy receives the stored row, loaded for all contexts in one query, or an unsaved model for a context declared in configuration. Before, each row was queried separately.
- `LocaleContextForm`, `LocaleContextsTable`, `LocaleForm` and `LocalesTable` are `@internal`.
- Localization's actions are injected into the Filament action closures.

### Removed
- Global search of locales: it had no page to open and queried the locales table on every search.
- Support for `laravel-tipi/localization` 0.2.

### Fixed
- Localization configuration errors (`InvalidLocalizationConfigurationException`) were shown as notifications instead of failing.
- The global default locale was never preselected when creating a context, because `fillForm()` replaced the field default.

### Upgrading from 0.2
1. Upgrade Localization to 0.3 as its changelog describes: the new configuration file, `schema:generate` and `migrate` for its tables, and `Gate::policy()` instead of the `policies` option.
2. If your code checked `Panel::getResources()` or `getPages()` for `LocaleResource` or `ManageLocaleContexts` to learn the storage driver, check `LocaleResource::canAccess()` or `ManageLocaleContexts::canAccess()` instead.
3. Contexts created or edited on the contexts page must include the global default locale. It is no longer added silently.

## 0.2.0

Requires `laravel-tipi/localization` ^0.2 and `laravel-tipi/support` ^1.0.12. It has no upgrade path from 0.1: install it as a new package.

### Added
- `FilamentLocalizationPlugin::context()`: each panel runs in a locale context (core `UseLocaleContext`), on full page loads and Livewire requests.
- Locale contexts management page (`ManageLocaleContexts`) for the `database` contexts driver.
- Delete locale action, an "Active" toggle when creating a locale, and drag-and-drop reordering through `ReorderLocales`.
- `switcher()`, `management()`, `localeManagement()`, `contextManagement()`, `navigationGroup()` and `FilamentLocalizationPlugin::get()`.
- Translatable UI (`tipi-filament-localization::*`), with publishable translations and views.
- Rejected core operations are shown as notifications.

### Changed
- The switcher lists the panel context's locales, remembers the choice per context (cookie), and renders nothing for a single-locale context.
- Locale forms validate with the core `LocaleRules` on the fields themselves.
- `LocaleForm::schema()` replaced by `LocaleForm::create()` and `LocaleForm::edit()`.
- The switcher's `context` and `showFlags` properties are locked.

### Removed
- Use of the removed core APIs: `SetRememberedLocale`, `RememberLocale`, `LocaleModelResolver`, `LocaleDriver`, `selectLocale()` and `supported()`.

### Fixed
- Editing a locale cleared its native abbreviation.
- The preference cookie was ignored when `->plugins()` was called before `->middleware()` on the panel.
- Selecting an unsupported locale caused a server error.
