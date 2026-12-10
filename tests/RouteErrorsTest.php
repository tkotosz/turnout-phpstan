<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Routes misused are reported where they are written: runs `phpstan analyse` on
 * tests/routes/errors.php and compares its errors with the `// error: <identifier>: <message start>`
 * comments there (each about the next line of code).
 *
 * Needs the framework (tkotosz/turnout) installed: CI leaves the group out until it is public.
 */
#[Group('framework')]
final class RouteErrorsTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/routes/errors.php';
    private const string CONFIG = __DIR__ . '/routes/phpstan.neon';

    public function testEveryMisuseIsReportedOnItsLine(): void
    {
        PHPStanErrors::assertSame(PHPStanErrors::expected(self::FIXTURE), PHPStanErrors::reported(self::CONFIG));
    }
}
