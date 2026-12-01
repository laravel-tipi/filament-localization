<?php

declare(strict_types=1);

namespace Tipi\Localization\Filament\Tests\Fixtures;

use Tipi\Localization\Models\Locale;

/**
 * A custom locale model with its own table, on another connection.
 */
final class CustomLocale extends Locale
{
    protected $table = 'tipi_locales';

    protected $connection = 'secondary';
}
