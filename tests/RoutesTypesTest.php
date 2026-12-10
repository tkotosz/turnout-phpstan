<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests;

use PHPStan\Testing\TypeInferenceTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * A route's parameters typed from its pattern, as an application gets them.
 *
 * Needs the framework (tkotosz/turnout) installed: CI leaves the group out until it is public.
 */
#[Group('framework')]
final class RoutesTypesTest extends TypeInferenceTestCase
{
    /** @return iterable<mixed> */
    public static function assertions(): iterable
    {
        yield from self::gatherAssertTypes(__DIR__ . '/data/routes.php');
    }

    #[DataProvider('assertions')]
    public function testTheTypeIsWorkedOut(string $assertType, string $file, mixed ...$args): void
    {
        $this->assertFileAsserts($assertType, $file, ...$args);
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
