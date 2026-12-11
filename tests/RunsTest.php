<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests;

use PHPStan\Testing\TypeInferenceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The framework's `Pipelines::resolve()` and `run()` given a class that makes a pipeline, by its
 * name: typed as that pipeline, its input checked; a pipeline built by hand typed as it is.
 *
 * Needs the framework (tkotosz/turnout) installed: CI leaves the group out until it is public.
 */
#[Group('framework')]
final class RunsTest extends TypeInferenceTestCase
{
    /** @return iterable<mixed> */
    public static function assertions(): iterable
    {
        yield from self::gatherAssertTypes(__DIR__ . '/data/runs.php');
    }

    #[DataProvider('assertions')]
    public function testTheTypeIsThePipelinesTheClassMakes(string $assertType, string $file, mixed ...$args): void
    {
        $this->assertFileAsserts($assertType, $file, ...$args);
    }

    public function testEveryMistakeIsReportedOnItsLine(): void
    {
        PHPStanErrors::assertSame(
            PHPStanErrors::expected(__DIR__ . '/runs/errors.php'),
            PHPStanErrors::reported(__DIR__ . '/runs/phpstan.neon'),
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
