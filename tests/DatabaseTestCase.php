<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Tests;

use Tipi\Localization\Models\Locale;
use Tipi\Localization\Models\LocaleContext;

/**
 * Database-backed locales and contexts, seeded with en (default), ka and
 * ru, all active. The configured contexts become "declared" contexts.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected array $localization = [
        'locales' => 'database',
        'contexts' => 'database',
        'locale_model' => Locale::class,
        'context_model' => LocaleContext::class,
    ];
}
