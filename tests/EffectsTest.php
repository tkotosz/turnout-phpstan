<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests;

use PHPUnit\Framework\TestCase;

/**
 * A step's #[Effects] mark checked against its type: each mistake in tests/effects/errors.php
 * reported where it is written (the `// error:` comments there), and nothing else.
 */
final class EffectsTest extends TestCase
{
    public function testAMarkAndATypeThatDisagreeAreReportedOnTheirLine(): void
    {
        PHPStanErrors::assertSame(
            PHPStanErrors::expected(__DIR__ . '/effects/errors.php'),
            PHPStanErrors::reported(__DIR__ . '/effects/phpstan.neon'),
        );
    }
}
