<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests;

use PHPStan\Testing\TypeInferenceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Classes named in pipeline calls: each `assertType()` in tests/data/class-names.php (a call given
 * classes by name typed as the same call given their objects), and the mistakes in
 * tests/class-names/errors.php reported where they are written (the `// error:` comments there).
 */
final class ClassNamesTest extends TypeInferenceTestCase
{
    /** @return iterable<mixed> */
    public static function assertions(): iterable
    {
        yield from self::gatherAssertTypes(__DIR__ . '/data/class-names.php');
    }

    #[DataProvider('assertions')]
    public function testTheTypeIsTheOneGivenTheObjects(string $assertType, string $file, mixed ...$args): void
    {
        $this->assertFileAsserts($assertType, $file, ...$args);
    }

    public function testEveryMistakeIsReportedOnItsLine(): void
    {
        PHPStanErrors::assertSame(
            PHPStanErrors::expected(__DIR__ . '/class-names/errors.php'),
            PHPStanErrors::reported(__DIR__ . '/class-names/phpstan.neon'),
        );
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../vendor/tkotosz/phpstan-utility-types/extension.neon',
            __DIR__ . '/../vendor/tkotosz/phpstan-no-throw/extension.neon',
            __DIR__ . '/../extension.neon',
        ];
    }
}
