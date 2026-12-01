<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Tests\Support;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Support\Facades\File;
use Livewire\LivewireServiceProvider;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;
use StijnVanouplines\BladeCountryFlags\BladeCountryFlagsServiceProvider;
use Symfony\Component\Process\Process;
use Tipi\DbSchema\DbSchemaServiceProvider;
use Tipi\Localization\Filament\FilamentLocalizationServiceProvider;
use Tipi\Localization\Filament\Tests\Fixtures\AdminPanelProvider;
use Tipi\Localization\Filament\Tests\TestCase;
use Tipi\Localization\LocalizationServiceProvider;

/**
 * A minimal Laravel application in a temporary directory, with Filament,
 * Localization, DB Schema and this package, and the "admin" panel of the
 * test fixtures. It runs in separate processes: "php artisan" (so
 * config:cache and route:cache are real) and a probe that handles one
 * HTTP request and reports what the request loaded and queried.
 */
final class TemporaryApplication
{
    private const array PROVIDERS = [
        BladeCaptureDirectiveServiceProvider::class,
        BladeHeroiconsServiceProvider::class,
        BladeIconsServiceProvider::class,
        BladeCountryFlagsServiceProvider::class,
        SupportServiceProvider::class,
        ActionsServiceProvider::class,
        FormsServiceProvider::class,
        InfolistsServiceProvider::class,
        NotificationsServiceProvider::class,
        SchemasServiceProvider::class,
        TablesServiceProvider::class,
        WidgetsServiceProvider::class,
        FilamentServiceProvider::class,
        LivewireServiceProvider::class,
        DbSchemaServiceProvider::class,
        LocalizationServiceProvider::class,
        FilamentLocalizationServiceProvider::class,
        AdminPanelProvider::class,
    ];

    private function __construct(public readonly string $path) {}

    /**
     * @param  array<string, mixed>  $localization  The application's config/tipi/localization.php.
     */
    public static function create(array $localization): self
    {
        $app = new self(TestCase::temporaryDirectory().'/app');
        $vendor = dirname(__DIR__, 2).'/vendor/autoload.php';
        $providers = implode(', ', array_map(fn (string $provider): string => '\\'.$provider.'::class', self::PROVIDERS));

        foreach (['app/Schemas', 'bootstrap/cache', 'config/tipi', 'database/migrations', 'database/schemas', 'routes', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $directory) {
            File::ensureDirectoryExists("{$app->path}/{$directory}");
        }

        $app->put('bootstrap/app.php', <<<PHP
            <?php

            require '{$vendor}';

            return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))
                ->withRouting(web: __DIR__.'/../routes/web.php')
                ->withProviders([{$providers}], withBootstrapProviders: false)
                ->withMiddleware()
                ->withExceptions()
                ->create();
            PHP);

        $app->put('artisan', <<<'PHP'
            <?php

            $app = require __DIR__.'/bootstrap/app.php';

            exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput));
            PHP);

        $app->put('routes/web.php', <<<'PHP'
            <?php

            Illuminate\Support\Facades\Route::middleware('web')->get('/plain', Tipi\Localization\Filament\Tests\Fixtures\PlainController::class);
            PHP);

        // en (default), ka and ru through Localization's action.
        $app->put('seed.php', <<<'PHP'
            <?php

            $app = require __DIR__.'/bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            $create = $app->make(Tipi\Localization\Actions\CreateLocale::class);
            $create->execute(new Tipi\Localization\Data\CreateLocaleData(code: 'en', name: 'English', nativeName: 'English'));
            $create->execute(new Tipi\Localization\Data\CreateLocaleData(code: 'ka', name: 'Georgian', nativeName: 'ქართული', active: true));
            $create->execute(new Tipi\Localization\Data\CreateLocaleData(code: 'ru', name: 'Russian', nativeName: 'Русский', active: true));
            PHP);

        $app->put('probe.php', <<<'PHP'
            <?php

            $app = require __DIR__.'/bootstrap/app.php';

            $queries = [];
            $app->make('events')->listen(Illuminate\Database\Events\QueryExecuted::class, function ($event) use (&$queries): void {
                $queries[] = $event->sql;
            });

            $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
            $response = $kernel->handle(Illuminate\Http\Request::create($argv[1], 'GET', server: ['HTTP_ACCEPT_LANGUAGE' => $argv[2] ?? 'en']));
            $content = (string) $response->getContent();

            preg_match('/<html\s+lang="([^"]*)"/', $content, $lang);

            echo json_encode([
                'config_cached' => $app->configurationIsCached(),
                'routes_cached' => $app->routesAreCached(),
                'status' => $response->getStatusCode(),
                'lang' => $lang[1] ?? null,
                'body' => str_starts_with(trim($content), '<') ? null : $content,
                'error' => isset($response->exception) ? get_class($response->exception).': '.$response->exception->getMessage() : null,
                'queries' => $queries,
                'connections' => array_keys($app['db']->getConnections()),
                'resolved' => array_values(array_filter([
                    Tipi\Localization\Config\LocalizationConfig::class,
                    Tipi\Localization\LocaleRegistry::class,
                    Tipi\Localization\LocaleContexts::class,
                    Tipi\Localization\Localization::class,
                ], fn (string $abstract): bool => $app->resolved($abstract))),
            ], JSON_THROW_ON_ERROR);
            PHP);

        $app->put('config/app.php', "<?php\n\nreturn ['key' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', 'env' => 'production', 'debug' => true];\n");
        $app->put('config/auth.php', "<?php\n\nreturn ['providers' => ['users' => ['driver' => 'eloquent', 'model' => Tipi\\Localization\\Filament\\Tests\\Fixtures\\User::class]]];\n");
        $app->put('config/cache.php', "<?php\n\nreturn ['default' => 'array'];\n");
        $app->put('config/database.php', "<?php\n\nreturn ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => database_path('database.sqlite'), 'prefix' => '', 'foreign_key_constraints' => true]], 'migrations' => ['table' => 'migrations']];\n");
        $app->put('config/session.php', "<?php\n\nreturn ['driver' => 'array'];\n");
        $app->put('config/tipi/localization.php', '<?php return '.var_export($localization, true).";\n");
        $app->put('database/database.sqlite', '');
        $app->put('composer.json', '{"autoload": {"psr-4": {"App\\\\": "app/"}}}');

        return $app;
    }

    /**
     * @return array{0: int, 1: string} The exit code and the output.
     */
    public function artisan(string ...$arguments): array
    {
        return $this->php('artisan', ...$arguments, ...['--no-interaction']);
    }

    /**
     * @return array{0: int, 1: string} The exit code and the output.
     */
    public function php(string ...$arguments): array
    {
        $process = new Process([PHP_BINARY, ...$arguments], $this->path);
        $process->run();

        return [(int) $process->getExitCode(), $process->getOutput().$process->getErrorOutput()];
    }

    /**
     * Handle one GET request in a new process.
     *
     * @return array<string, mixed>
     */
    public function probe(string $uri, string $acceptLanguage = 'en'): array
    {
        $process = new Process([PHP_BINARY, 'probe.php', $uri, $acceptLanguage], $this->path);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function put(string $file, string $contents): void
    {
        File::put("{$this->path}/{$file}", $contents);
    }
}
