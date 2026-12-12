<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests;

use PHPUnit\Framework\TestCase;

final class IntoTest extends TestCase
{
    public function testThePartsThatDoNotFitTheClassAreReportedWhereIntoIsWritten(): void
    {
        PHPStanErrors::assertSame(
            PHPStanErrors::expected(__DIR__ . '/into/errors.php'),
            PHPStanErrors::reported(__DIR__ . '/into/phpstan.neon'),
        );
    }
}
