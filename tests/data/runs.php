<?php

declare(strict_types=1);

namespace Turnout\PHPStan\Extension\Tests\Data\Runs;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;

use function PHPStan\Testing\assertType;

final class Visitor {}
final class Greeting {}
final class InvalidName implements DomainError {}

#[NoThrow]
final class Greet { public function __invoke(Visitor $v): Greeting|InvalidName { return spl_object_id($v) > 0 ? new Greeting() : new InvalidName(); } }

/** A use case: makes a pipeline. */
final class Visit
{
    /** @return Pipeline<Visitor, Greeting, InvalidName> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(Visitor::class)->pipe(Greet::class);
    }
}

function runs(Pipelines $pipelines): void
{
    // a class that makes a pipeline, named as where a pipeline names it: typed as that pipeline
    assertType(
        'Turnout\PHPStan\Extension\Tests\Data\Runs\Greeting|Turnout\PHPStan\Extension\Tests\Data\Runs\InvalidName',
        $pipelines->run(Visit::class, new Visitor()),
    );
    assertType(
        'Turnout\Pipeline\Pipeline<Turnout\PHPStan\Extension\Tests\Data\Runs\Visitor, Turnout\PHPStan\Extension\Tests\Data\Runs\Greeting, Turnout\PHPStan\Extension\Tests\Data\Runs\InvalidName>',
        $pipelines->resolve(Visit::class),
    );

    // a pipeline built by hand: typed by the framework's own PHPDoc
    assertType(
        'Turnout\PHPStan\Extension\Tests\Data\Runs\Greeting|Turnout\PHPStan\Extension\Tests\Data\Runs\InvalidName',
        $pipelines->run(Pipeline::for(Visitor::class)->pipe(Greet::class), new Visitor()),
    );
}
