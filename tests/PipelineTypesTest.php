<?php

declare(strict_types=1);

namespace Pipeline\PHPStan\Extension\Tests;

use PHPStan\Testing\TypeInferenceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** The library's pipelines typed as an application gets them: with the three extensions. */
final class PipelineTypesTest extends TypeInferenceTestCase
{
    /** @return iterable<mixed> */
    public static function assertions(): iterable
    {
        yield from self::gatherAssertTypes(__DIR__ . '/data/pipelines.php');
    }

    #[DataProvider('assertions')]
    public function testTheTypeIsWorkedOut(string $assertType, string $file, mixed ...$args): void
    {
        $this->assertFileAsserts($assertType, $file, ...$args);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../vendor/pipeline/phpstan-utility-types/extension.neon',
            __DIR__ . '/../vendor/pipeline/phpstan-no-throw/extension.neon',
            __DIR__ . '/../extension.neon',
        ];
    }
}
