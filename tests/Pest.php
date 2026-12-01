<?php

declare(strict_types=1);

use Tipi\Localization\Filament\Tests\DatabaseTestCase;
use Tipi\Localization\Filament\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature/Panels', 'Feature/Switcher', 'Feature/Storage', 'Feature/Application');
pest()->extend(DatabaseTestCase::class)->in('Feature/Management');
